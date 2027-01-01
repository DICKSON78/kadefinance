<?php

namespace App\Models;

use App\Models\Concerns\HasLocation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasFactory, HasLocation, SoftDeletes;

    protected $fillable = [
        'is_tax_exempt', 'no_campaigns', 'registered_by', 'wants_offers', 'offers_agreed_at', 'offers_agreed_how', 'brought_by', 'left_on', 'left_reason', 'left_note',
        'client_no', 'first_name', 'middle_name', 'last_name', 'gender',
        'phone', 'phone2', 'email', 'date_of_birth',
        'id_type', 'id_number', 'address',
        'region_id', 'district_id', 'ward_id', 'street_id', 'occupation', 'employer',
        'profile_photo', 'institution_id', 'branch_id', 'sector_id', 'is_active',
        'marital_status', 'dependents', 'monthly_income', 'monthly_expenses',
        'estimated_assets', 'other_loan_details', 'is_pep',
        'consent_shared', 'consent_date', 'loan_limit',
        'has_disability', 'is_formally_employed',
        'next_of_kin_name', 'next_of_kin_relationship', 'next_of_kin_phone', 'bank_name', 'bank_account_no',
        'died_on', 'death_certificate_no', 'estate_letter_no',
        'check_no', 'vote_code', 'department_code', 'work_station',
    ];

    protected $casts = [
        'is_tax_exempt' => 'boolean',
        'no_campaigns' => 'boolean', 'wants_offers' => 'boolean', 'offers_agreed_at' => 'datetime', 'left_on' => 'date',
        'date_of_birth' => 'date',
        'died_on' => 'date',
        'is_active' => 'boolean',
        'dependents' => 'integer',
        'is_pep' => 'boolean',
        'consent_shared' => 'boolean',
        'has_disability' => 'boolean',
        'is_formally_employed' => 'boolean',
        'consent_date' => 'date',
    ];

    /** The address of their picture, or null when none was taken. */
    public function photoUrl(): ?string
    {
        return str_starts_with((string) $this->profile_photo, 'photos/') ? route('clients.photo', ['client' => $this->id, 'v' => substr($this->profile_photo, -12, 8)], false) : null;
    }

    public static function nextNumber(?Institution $institution): string
    {
        return 'CUS-'.($institution?->code ?? 'KADE').'-'.str_pad((string) ((self::withoutGlobalScopes()->max('id') ?? 0) + 1), 5, '0', STR_PAD_LEFT);
    }

    /** @return Collection<int, self> Active clients with this phone, however it was written down. */
    public static function withPhone(string $phone): Collection
    {
        $digits = fn (?string $value): string => substr((string) preg_replace('/\D/', '', (string) $value), -9);
        $wanted = $digits($phone);

        // Phones are kept as they were typed, so the last figures narrow the list and the rest is compared here.
        return strlen($wanted) < 9 ? new Collection : self::where('is_active', true)->where('phone', 'like', '%'.substr($wanted, -2))->get()->filter(fn (self $client) => $digits($client->phone) === $wanted)->values();
    }

    public function getFullNameAttribute()
    {
        return trim(implode(' ', array_filter([
            $this->first_name, $this->middle_name, $this->last_name,
        ])));
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    /** Why a client left, in words that can be counted. */
    public const LEFT_FOR = ['price' => 'The interest or fees are too high', 'service' => 'Was not served well', 'slow' => 'It took too long', 'amount' => 'The loan was too small', 'other' => 'Went to another lender', 'moved' => 'Moved away', 'closed' => 'The business closed', 'no_need' => 'Needs no loan now', 'refused' => 'We refused them', 'unknown' => 'They did not say'];

    /** The client who told this one about us. */
    public function broughtBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'brought_by');
    }

    /** @return HasMany<Client, $this> */
    public function brought(): HasMany
    {
        return $this->hasMany(self::class, 'brought_by');
    }

    /** @return HasOne<CreditScore, $this> */
    public function latestScore(): HasOne
    {
        return $this->hasOne(CreditScore::class)->latestOfMany();
    }

    public function loans()
    {
        return $this->hasMany(Loan::class);
    }

    /** @return HasMany<VicobaMember, $this> Places in savings groups, each with its own shares and loans. */
    public function vicobaPlaces(): HasMany
    {
        return $this->hasMany(VicobaMember::class, 'client_id');
    }

    /**
     * What is owed to savings groups, which no credit bureau shows. Without the signed consent of regulation 27 of GN 678 of 2019 a lender may not see it.
     *
     * @return array{owed: float, late: float, groups: list<string>, isHidden: bool}
     */
    public function vicobaDebts(): array
    {
        if (! $this->consent_shared) {
            return ['owed' => 0.0, 'late' => 0.0, 'groups' => [], 'isHidden' => $this->vicobaPlaces()->whereHas('group', fn ($query) => $query->where('is_vicoba', true))->where('is_active', true)->exists()];
        }
        $loans = VicobaLoan::whereIn('member_id', $this->vicobaPlaces()->select('id'))->where('status', 'Open')->with(['repayments', 'group'])->get();

        return ['owed' => round((float) $loans->sum('balance'), 2), 'late' => round((float) $loans->sum('arrears'), 2), 'groups' => $loans->pluck('group.name')->unique()->values()->all(), 'isHidden' => false];
    }

    /** Loans of others that this client owes together with them. */
    public function sharedLoans(): BelongsToMany
    {
        return $this->belongsToMany(Loan::class, 'loan_co_borrowers')->withPivot('relationship')->withTimestamps();
    }

    public function activeLoans()
    {
        return $this->loans()->whereIn('status', ['Approved', 'Disbursed', 'Active']);
    }

    public function savingsAccounts()
    {
        return $this->hasMany(SavingsAccount::class);
    }

    public function groups()
    {
        return $this->belongsToMany(Group::class, 'group_members')
            ->withPivot(['role', 'member_no', 'share_capital', 'social_fund'])
            ->withTimestamps();
    }

    public function centers()
    {
        return $this->belongsToMany(Center::class, 'center_members')->withTimestamps();
    }

    /** Checks of who the client is, the latest first. */
    public function checks(): HasMany
    {
        return $this->hasMany(ClientCheck::class)->latest('checked_on')->latest('id');
    }

    /** @return HasMany<IdentityLookup, $this> What the register of identities said, the latest first. */
    public function identityLookups(): HasMany
    {
        return $this->hasMany(IdentityLookup::class)->latest('id');
    }

    /** What credit bureaus said, the latest first. */
    public function bureauReports(): HasMany
    {
        return $this->hasMany(BureauReport::class)->latest('reported_on')->latest('id');
    }

    public function family(): HasMany
    {
        return $this->hasMany(FamilyMember::class)->orderBy('id');
    }

    /** @return HasMany<FamilyMember, $this> Who gets the money when the client dies. */
    public function heirs(): HasMany
    {
        return $this->family()->where('heir_share', '>', 0);
    }

    public function letters(): HasMany
    {
        return $this->hasMany(Letter::class)->latest('id');
    }

    /** Fees that belong to no loan and no account. */
    public function fees(): HasMany
    {
        return $this->hasMany(ChargeApplication::class, 'reference_id')->where('reference_type', 'client')->latest('id');
    }

    public function surveyReplies()
    {
        return $this->hasMany(SurveyReply::class)->latest('taken_on')->latest('id');
    }

    public function fixedDeposits()
    {
        return $this->hasMany(FixedDeposit::class);
    }

    public function recurringDeposits()
    {
        return $this->hasMany(RecurringDeposit::class);
    }
}
