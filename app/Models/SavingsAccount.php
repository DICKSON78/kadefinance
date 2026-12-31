<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

class SavingsAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'account_no', 'client_id', 'product_id', 'balance', 'interest_accrued',
        'tenor_days', 'maturity_date', 'maturity_amount', 'interest_rate',
        'auto_renewal', 'auto_renewal_count', 'status',
        'opened_at', 'closed_at', 'institution_id', 'branch_id', 'created_by',
        'is_dormant', 'dormant_date', 'held_amount', 'held_reason',
        'overdraft_limit', 'interest_to_id', 'unclaimed_amount', 'unclaimed_on',
        'kind', 'title', 'group_id', 'signs_needed', 'inactive_since', 'woken_on',
        'blocked', 'block_reason', 'blocked_on',
        'goal_name', 'goal_amount', 'goal_date', 'goal_locked', 'goal_reached_on',
    ];

    protected $casts = [
        'maturity_date' => 'date',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'auto_renewal' => 'boolean',
        'is_dormant' => 'boolean',
        'dormant_date' => 'date',
        'unclaimed_on' => 'date',
        'inactive_since' => 'date',
        'woken_on' => 'date',
        'blocked_on' => 'date',
        'goal_amount' => 'float',
        'goal_date' => 'date',
        'goal_locked' => 'boolean',
        'goal_reached_on' => 'date',
    ];

    protected $attributes = ['kind' => self::SINGLE, 'signs_needed' => 1];

    public const SINGLE = 'single';

    public const JOINT = 'joint';

    public const MINOR = 'minor';

    public const GROUP = 'group';

    public const KINDS = [self::SINGLE => 'One owner', self::JOINT => 'Joint owners', self::MINOR => 'A child, with a guardian', self::GROUP => 'A group'];

    /** The law calls an account inactive when its owner has not used it for five months, and dormant after twelve. */
    public const INACTIVE_MONTHS = 5;

    public const DORMANT_DAYS = 365;

    /** How long an account that slept is still watched after money came in. */
    public const WATCHED_DAYS = 30;

    public const BLOCKS = ['out' => 'Nothing may leave', 'in' => 'Nothing may come in', 'all' => 'Nothing may move'];

    /** @param  'in'|'out'  $way */
    public function isBlocked(string $way): bool
    {
        return in_array($this->blocked, [$way, 'all'], true);
    }

    /** Whether the owner asked that nothing leaves before the goal, and neither its amount nor its day has come. */
    public function isKeptForGoal(): bool
    {
        return $this->goal_locked && $this->goal_amount > 0 && ! $this->goal_reached_on && (! $this->goal_date || $this->goal_date->isFuture());
    }

    public function goalText(): string
    {
        return 'This account is locked for '.$this->goal_name.' until it holds TZS '.number_format($this->goal_amount).($this->goal_date ? ' or '.$this->goal_date->format('d M Y').' comes' : '').'.';
    }

    /** What must come in each month to be there in time; null when there is no day to be ready by. */
    public function goalMonthly(): ?float
    {
        $left = $this->goal_amount - (float) $this->balance;
        if (! $this->goal_date?->isFuture() || $left <= 0) {
            return null;
        }

        return ceil($left / max(1, (int) ceil(today()->diffInMonths($this->goal_date))));
    }

    public function blockedText(): string
    {
        return 'Account '.$this->account_no.' is blocked since '.$this->blocked_on?->format('d M Y').': '.$this->block_reason.'.';
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
    }

    /** Whether money may only leave with the agreement of a second person. */
    public function isWatched(): bool
    {
        return $this->is_dormant || $this->status === 'Unclaimed' || ($this->woken_on !== null && $this->woken_on->copy()->addDays(self::WATCHED_DAYS)->gte(today()));
    }

    /** Compulsory savings stay until the loan they came with is paid. */
    public function keptForLoan(): bool
    {
        return (bool) $this->product?->is_compulsory && Loan::withoutGlobalScopes()->where('client_id', $this->client_id)->whereIn('status', ['Disbursed', 'Active'])->exists();
    }

    /** @return HasMany<SavingsPerson, $this> */
    public function people(): HasMany
    {
        return $this->hasMany(SavingsPerson::class)->orderBy('id');
    }

    /**
     * Who may sign for money that leaves the account. The owner is number 0; a child does not sign.
     *
     * @return array<int, string>
     */
    public function signers(): array
    {
        return ($this->kind === self::MINOR ? [] : [0 => (string) $this->client?->full_name]) + $this->people->where('may_sign', true)->pluck('full_name', 'id')->all();
    }

    /** Whose account it is, in words. */
    public function ownerName(): string
    {
        $owner = (string) $this->client?->full_name;

        return match ($this->kind) {
            self::GROUP => $this->title ?: $owner,
            self::JOINT => implode(' and ', [$owner, ...$this->people->where('role', 'owner')->pluck('full_name')]),
            default => $owner,
        };
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * Active accounts on which the client did nothing since a date. Interest and charges do not count.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUntouchedSince(Builder $query, \DateTimeInterface $date): void
    {
        $query->where('status', 'Active')
            ->where(fn (Builder $opened) => $opened->whereNull('opened_at')->orWhere('opened_at', '<', $date))
            ->whereDoesntHave('transactions', fn (Builder $transactions) => $transactions->withoutGlobalScopes()
                ->whereIn('type', SavingsTransaction::BY_CLIENT)->where('created_at', '>=', $date));
    }

    /** Savings of this account that stand behind loans today. */
    public function guaranteed(): float
    {
        return round(LoanGuarantee::withoutGlobalScopes()->where('savings_account_id', $this->id)->standing()->get()->sum(fn (LoanGuarantee $guarantee) => $guarantee->left()), 2);
    }

    /** What can still be promised or held. */
    public function freeToHold(): float
    {
        return round(max(0, (float) $this->balance - (float) $this->held_amount - $this->guaranteed()), 2);
    }

    /** What the bank side may still take or pay out: the balance and the overdraft, less what is held. */
    public function freeToSpend(): float
    {
        return round((float) $this->balance + (float) $this->overdraft_limit - (float) $this->held_amount - $this->guaranteed(), 2);
    }

    /** @return HasMany<ChargeApplication, $this> Charges whose day came but that are not paid yet. */
    public function chargesDue(): HasMany
    {
        return $this->hasMany(ChargeApplication::class, 'reference_id')->where('reference_type', 'savings_account')->where('status', ChargeApplication::DUE)->orderBy('due_on')->orderBy('id');
    }

    /** @return BelongsTo<SavingsAccount, $this> The account that gets the interest of this one. */
    public function interestTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'interest_to_id');
    }

    /** The last day of the product's lock-in, or null once the money is free. */
    public function lockedUntil(): ?Carbon
    {
        $days = (int) $this->product?->lock_in_period_days;
        $until = $days > 0 ? ($this->opened_at ?? $this->created_at)->copy()->startOfDay()->addDays($days) : null;

        return $until?->gt(today()) ? $until : null;
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function product()
    {
        return $this->belongsTo(SavingsProduct::class, 'product_id');
    }

    public function transactions()
    {
        return $this->hasMany(SavingsTransaction::class);
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}
