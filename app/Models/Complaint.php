<?php

namespace App\Models;

use App\Services\Insurance\Numbers;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Complaint extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'number', 'client_id', 'complainant_name', 'contact', 'channel', 'category', 'description', 'amount', 'priority', 'status', 'received_at', 'answer_by',
        'extended_at', 'extension_reason', 'about_user_id', 'assigned_to', 'response', 'outcome', 'given_back', 'resolved_at', 'resolved_by', 'bank_asked_on', 'bank_answered_on', 'created_by',
    ];

    protected $casts = [
        'received_at' => 'datetime', 'answer_by' => 'datetime', 'extended_at' => 'datetime', 'resolved_at' => 'date',
        'bank_asked_on' => 'date', 'bank_answered_on' => 'date', 'amount' => 'float', 'given_back' => 'float',
    ];

    /** What it is about => hours to answer in. Financial Consumer Protection Regulations, GN 884 of 2019, first schedule. */
    public const LENDER_TIMES = ['Loan' => 336, 'Savings' => 8, 'Mobile money' => 6, 'Bank transfer' => 24, 'Charges' => 336, 'Staff' => 336, 'Other' => 336];

    /** No schedule is set for insurers; they keep the longest one as their target. */
    public const INSURER_TIMES = ['Claim' => 336, 'Premium' => 336, 'Policy' => 336, 'Agent or broker' => 336, 'Staff' => 336, 'Other' => 336];

    public const CHANNELS = ['Walk-in', 'Phone', 'Email', 'Letter', 'Client page'];

    /** How it ended => the column it stands in on the monthly form of the Bank. */
    public const OUTCOMES = ['Put right' => 'Resolved', 'Explained' => 'Resolved', 'Not agreed' => 'Not resolved', 'Withdrawn' => 'Withdrawn'];

    public const DAYS_FOR_THE_BANK = 10;

    private const LONGEST = 336;

    protected static function booted(): void
    {
        static::creating(function (Complaint $complaint): void {
            $complaint->number ??= $complaint->institution_id ? Numbers::next('complaints', 'number', 'CMP', $complaint->institution_id) : null;
        });
        static::saving(function (Complaint $complaint): void {
            // A complaint that moves to another kind or day gets the time of that kind, with what was added to it.
            if ($complaint->received_at && ($complaint->answer_by === null || $complaint->isDirty(['received_at', 'category']))) {
                $complaint->answer_by = $complaint->limit($complaint->extended_at !== null);
            }
        });
    }

    /** Above it the time runs in hours; days end when the day ends. */
    public static function hours(?string $category): int
    {
        return [...self::INSURER_TIMES, ...self::LENDER_TIMES][$category] ?? self::LONGEST;
    }

    public static function timeInWords(?string $category): string
    {
        $hours = self::hours($category);

        return $hours > 24 ? intdiv($hours, 24).' days' : $hours.' hours';
    }

    /** When the answer is due. Late answers may take half the time more, once. */
    public function limit(bool $isExtended = false): Carbon
    {
        $hours = self::hours($this->category);
        $hours += $isExtended ? intdiv($hours, 2) : 0;
        $end = $this->received_at->copy()->addHours($hours);

        return $hours > 36 ? $end->endOfDay()->startOfSecond() : $end;
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function aboutUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'about_user_id');
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['Resolved', 'Closed'], true);
    }

    public function answerBy(): Carbon
    {
        return $this->answer_by ?? $this->limit();
    }

    public function isLate(): bool
    {
        return $this->isOpen() && $this->answerBy()->isPast();
    }

    public function bankWaits(): bool
    {
        return $this->bank_asked_on !== null && $this->bank_answered_on === null;
    }

    public function answerBankBy(): ?Carbon
    {
        return $this->bank_asked_on?->copy()->addDays(self::DAYS_FOR_THE_BANK);
    }

    /** The phone in what they left, if it is one. */
    public function phone(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->contact);

        return strlen($digits) >= 9 && ! str_contains((string) $this->contact, '@') ? $this->contact : $this->client?->phone;
    }
}
