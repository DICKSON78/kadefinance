<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Submitted, then Approved or Rejected; an approved claim becomes Paid once it settles the loan. */
class InsuranceClaim extends Model
{
    public const EVENTS = ['Death', 'Permanent disability', 'Critical illness', 'Loss of business', 'Fire', 'Theft', 'Other'];

    /** An insurer that says nothing this long is asked again. */
    public const FOLLOW_DAYS = 14;

    /** What an insurer asks for, by what happened. */
    private const PAPERS = [
        'Death' => ['Death certificate', 'Burial permit or letter of the local government', 'ID of the borrower'],
        'Permanent disability' => ['Medical report of the disability', 'ID of the borrower'],
        'Critical illness' => ['Medical report', 'ID of the borrower'],
        'Loss of business' => ['Letter of the local government', 'Pictures of the business'],
        'Fire' => ['Report of the fire brigade', 'Police report', 'Pictures of the damage'],
        'Theft' => ['Police report'],
    ];

    protected $fillable = [
        'sent_on', 'insurer_reference', 'follow_ups',
        'institution_id', 'claim_no', 'loan_id', 'insurer_id', 'event', 'event_date', 'details',
        'amount_claimed', 'amount_paid', 'status', 'decision_note', 'decided_on', 'paid_on', 'repayment_id', 'created_by',
    ];

    protected $casts = ['sent_on' => 'date', 'follow_ups' => 'array', 'event_date' => 'date', 'decided_on' => 'date', 'paid_on' => 'date'];

    /** @return list<string> */
    public function papers(): array
    {
        return self::PAPERS[$this->event] ?? [];
    }

    /** @return list<string> */
    public function missing(): array
    {
        return array_values(array_diff($this->papers(), $this->documents->pluck('type')->all()));
    }

    /** The day somebody last spoke with the insurer. */
    public function lastWord(): ?Carbon
    {
        $last = collect($this->follow_ups)->max('on');

        return $last && $this->sent_on?->lt($last) ? Carbon::parse($last) : $this->sent_on;
    }

    public function isQuiet(): bool
    {
        return $this->status === 'Submitted' && $this->sent_on !== null && $this->lastWord()->lte(today()->subDays(self::FOLLOW_DAYS));
    }

    public function step(): string
    {
        return match (true) {
            $this->status !== 'Submitted' => $this->status, $this->insurer_id === null => 'To decide', $this->sent_on === null => 'Not sent', default => 'With the insurer',
        };
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<Insurer, $this> */
    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class);
    }
}
