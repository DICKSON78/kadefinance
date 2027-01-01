<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VicobaFundLedger extends Model
{
    use HasFactory;

    protected $table = 'vicoba_fund_ledger';

    protected $fillable = [
        'institution_id', 'group_id', 'meeting_id', 'member_id', 'client_id',
        'type', 'direction', 'amount', 'note',
        'fund', 'category', 'happened_on', 'cycle_number', 'place', 'reference', 'collateral', 'own_part', 'loan_id', 'reversed_at', 'reversed_by', 'reversal_reason',
    ];

    protected $casts = ['happened_on' => 'date', 'amount' => 'decimal:2', 'collateral' => 'decimal:2', 'reversed_at' => 'datetime'];

    /** What was taken back does not count, but stays to be seen. */
    protected static function booted(): void
    {
        static::addGlobalScope('not_reversed', fn (Builder $query) => $query->whereNull($query->qualifyColumn('reversed_at')));
        static::creating(function (self $entry): void {
            $entry->happened_on ??= $entry->meeting?->meeting_date ?? today();
            $entry->cycle_number ??= $entry->group?->cycle_number ?? 1;
            $entry->fund ??= in_array($entry->type, ['Social_Fund', 'Social_Fund_Out', 'Fine'], true) ? 'social_fund' : 'loan_fund';
        });
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function meeting()
    {
        return $this->belongsTo(VicobaMeeting::class);
    }

    /** @return BelongsTo<User, $this> Who took the entry back. */
    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /** @return BelongsTo<VicobaLoan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(VicobaLoan::class, 'loan_id');
    }

    public function member()
    {
        return $this->belongsTo(VicobaMember::class, 'member_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
