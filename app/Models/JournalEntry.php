<?php

namespace App\Models;

use App\Services\YearEnd;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class JournalEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'journal_no', 'entry_date', 'description',
        'reference_type', 'reference_id', 'status',
        'created_by', 'approved_by', 'approved_at',
        'institution_id', 'branch_id', 'voided_by', 'voided_at', 'void_reason',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'approved_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    /** Nothing may enter, leave or move within a closed period, whoever writes the journal. */
    protected static function booted(): void
    {
        // The number comes from the row itself, so two people posting at one moment never get the same.
        static::creating(function (self $entry): void {
            $entry->journal_no ??= 'NEW-'.Str::uuid();
        });
        static::created(function (self $entry): void {
            if (str_starts_with($entry->journal_no, 'NEW-')) {
                $entry->forceFill(['journal_no' => 'JE-'.$entry->entry_date->format('Y').'-'.str_pad((string) $entry->id, 5, '0', STR_PAD_LEFT)])->saveQuietly();
            }
        });
        static::saving(function (self $entry): void {
            if ($entry->exists && ! $entry->isDirty(['status', 'entry_date'])) {
                return;
            }

            // Closing a year comes after its months were closed.
            if (in_array($entry->reference_type, YearEnd::TYPES, true)) {
                return;
            }

            $institutionId = $entry->institution_id ?? Tenant::currentId();
            AccountingPeriod::assertOpen($institutionId, $entry->entry_date);

            if ($entry->exists && $entry->isDirty('entry_date')) {
                AccountingPeriod::assertOpen($institutionId, $entry->getOriginal('entry_date'));
            }
        });
    }

    public function lines()
    {
        return $this->hasMany(JournalEntryLine::class, 'journal_id');
    }

    protected function totalDebit(): Attribute
    {
        return Attribute::get(fn (): float => (float) $this->lines->sum('debit'));
    }

    protected function totalCredit(): Attribute
    {
        return Attribute::get(fn (): float => (float) $this->lines->sum('credit'));
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function voidedBy()
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function isBalanced(): bool
    {
        return $this->lines->sum('debit') === $this->lines->sum('credit');
    }
}
