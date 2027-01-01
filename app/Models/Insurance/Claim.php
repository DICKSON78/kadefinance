<?php

namespace App\Models\Insurance;

use App\Models\Branch;
use App\Models\Document;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A loss reported on a policy, followed step by step until it is paid or refused. */
class Claim extends Model
{
    public const OPEN = ['Registered', 'Assessment', 'Approved'];

    public const DOCUMENTS = [
        'Claim form', 'Police report', 'Photo', 'Driving licence', 'Registration card', 'Repair estimate', 'Invoice or receipt',
        'Assessor report', 'Medical report', 'Death certificate', 'Signed discharge voucher', 'Other',
    ];

    /** Days the insured has to report a loss in writing. */
    public const REPORT_DAYS = 7;

    /** Why a claim is refused, as it stands in the letter: English and Swahili. */
    public const REFUSALS = [
        'not_covered' => ['The policy does not cover this kind of loss', 'Bima yako haihusishi hasara ya aina hii'],
        'no_cover' => ['There was no cover on the day of the loss', 'Siku ya tukio hakukuwa na bima inayotumika'],
        'premium' => ['The premium was not paid as agreed', 'Malipo ya bima hayakulipwa kama mlivyokubaliana'],
        'late' => ['The loss was reported too late', 'Hasara ilitolewa taarifa kwa kuchelewa'],
        'papers' => ['The papers we asked for were not brought', 'Nyaraka tulizoomba hazikuletwa'],
        'untrue' => ['What we were told does not agree with what we found', 'Maelezo tuliyopewa hayalingani na tulichokikuta'],
        'below_excess' => ['The loss is below the part you carry yourself', 'Hasara ni ndogo kuliko kiasi unachobeba mwenyewe'],
        'other' => ['Another reason', 'Sababu nyingine'],
    ];

    /** What the customer reads on their own page for each status. */
    public const SEEN_AS = ['Registered' => 'We got it', 'Assessment' => 'Being checked', 'Approved' => 'Accepted', 'Settled' => 'Paid in full', 'Rejected' => 'Refused'];

    /** Days to tell the claimant in writing that a claim was refused. */
    public const TELL_DAYS = 7;

    public const TOLD_HOW = ['Letter given by hand', 'Letter sent by post', 'Email', 'WhatsApp'];

    /** Days from the last paper to the voucher when no assessor is sent. */
    public const FAST_DAYS = 7;

    /** The setting with the largest loss that is settled without an assessor. Nothing or 0 is off. */
    public const FAST_LIMIT = 'ins_fast_limit';

    protected $table = 'ins_claims';

    protected $guarded = ['id'];

    protected $casts = [
        'loss_on' => 'date', 'notified_on' => 'date', 'acknowledged_on' => 'date', 'documents_on' => 'date', 'assessor_on' => 'date', 'report_on' => 'date',
        'decided_on' => 'date', 'voucher_on' => 'date', 'signed_on' => 'date', 'closed_on' => 'date', 'refused_on' => 'date', 'refusal_told_on' => 'date', 'without_assessor' => 'boolean',
        'estimate' => 'decimal:2', 'assessed_amount' => 'decimal:2', 'excess' => 'decimal:2', 'approved_amount' => 'decimal:2',
        'screening' => 'array', 'screened_at' => 'datetime',
    ];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PolicyItem::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(ClaimMovement::class);
    }

    public function shares(): HasMany
    {
        return $this->hasMany(ClaimShare::class);
    }

    public function cessions(): HasMany
    {
        return $this->hasMany(ClaimCession::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function tone(): string
    {
        return match ($this->status) {
            'Registered' => 'blue',
            'Assessment' => 'amber',
            'Approved', 'Settled' => 'green',
            'Rejected' => 'red',
            default => 'gray',
        };
    }

    public function total(string $type): float
    {
        return round((float) $this->movements->where('type', $type)->sum('amount'), 2);
    }

    /** Money set aside and not paid yet. */
    public function reserve(): float
    {
        return round($this->total('Reserve') - $this->total('Payment'), 2);
    }

    /** What the claim costs the company before reinsurance: paid, still set aside, and fees, less what was recovered. */
    public function incurred(): float
    {
        return round($this->total('Reserve') + $this->total('Fee') - $this->total('Recovery'), 2);
    }

    /**
     * The steps of a claim with the day each was done and the day it had to be done, from the
     * Guideline on Insurance Claims Management of 2022.
     *
     * @return list<array{key: string, label: string, by: string, done: CarbonInterface|null, due: CarbonInterface|null}>
     */
    public function steps(): array
    {
        $after = fn (?CarbonInterface $date, int $days): ?CarbonInterface => $date?->copy()->addDays($days);
        $paidOn = $this->status === 'Settled' ? $this->movements->where('type', 'Payment')->max('moved_on') : null;

        $voucherDue = $this->without_assessor ? $after($this->documents_on, self::FAST_DAYS) : $after($this->report_on, 7);

        $steps = [
            ['key' => 'acknowledged_on', 'label' => 'Claim acknowledged and claim form sent', 'by' => 'Company', 'done' => $this->acknowledged_on, 'due' => $after($this->notified_on, 2)],
            ['key' => 'documents_on', 'label' => 'All documents received', 'by' => 'Claimant', 'done' => $this->documents_on, 'due' => $after($this->acknowledged_on, 7)],
            ...($this->without_assessor ? [
                ['key' => 'report_on', 'label' => 'Loss worked out without an assessor', 'by' => 'Company', 'done' => $this->report_on, 'due' => $after($this->documents_on, self::FAST_DAYS)],
            ] : [
                ['key' => 'assessor_on', 'label' => 'Assessor appointed', 'by' => 'Company', 'done' => $this->assessor_on, 'due' => $after($this->documents_on, 2)],
                ['key' => 'report_on', 'label' => 'Assessor report received', 'by' => 'Assessor', 'done' => $this->report_on, 'due' => $after($this->assessor_on, 30)],
            ]),
            ['key' => 'decided_on', 'label' => 'Decision made', 'by' => 'Company', 'done' => $this->decided_on, 'due' => $voucherDue],
        ];
        if ($this->status !== 'Rejected') {
            $steps[] = ['key' => 'voucher_on', 'label' => 'Discharge voucher sent', 'by' => 'Company', 'done' => $this->voucher_on, 'due' => $voucherDue];
            $steps[] = ['key' => 'signed_on', 'label' => 'Discharge voucher signed', 'by' => 'Claimant', 'done' => $this->signed_on, 'due' => $after($this->voucher_on, 7)];
            $steps[] = ['key' => 'paid', 'label' => 'Claim paid', 'by' => 'Company', 'done' => $paidOn, 'due' => $after($this->signed_on, 45)];
        }

        if ($this->refused_on) {
            $steps[] = ['key' => 'refusal_told_on', 'label' => 'Claimant told why in writing', 'by' => 'Company', 'done' => $this->refusal_told_on, 'due' => $after($this->refused_on, self::TELL_DAYS)];
        }

        // What was not done before a refusal will not be done any more.
        return $this->status === 'Rejected' ? array_values(array_filter($steps, fn (array $step): bool => $step['done'] !== null || $step['key'] === 'refusal_told_on')) : $steps;
    }

    /** @return array{key: string, label: string, by: string, done: CarbonInterface|null, due: CarbonInterface|null}|null The step that has to happen now. */
    public function nextStep(): ?array
    {
        if (! $this->isOpen()) {
            return null;
        }

        return collect($this->steps())->first(fn (array $step) => $step['done'] === null);
    }

    /** Refused, and the claimant has no letter yet. */
    public function isUntold(): bool
    {
        return $this->status === 'Rejected' && $this->refused_on !== null && $this->refusal_told_on === null;
    }

    public function isLate(): bool
    {
        return ($this->nextStep()['due'] ?? null)?->lt(today()) ?? false;
    }

    public function reportedLate(): bool
    {
        return $this->loss_on->copy()->addDays(self::REPORT_DAYS)->lt($this->notified_on);
    }
}
