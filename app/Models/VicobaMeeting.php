<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VicobaMeeting extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'group_id', 'meeting_no', 'meeting_date', 'status',
        'shares_collected', 'social_fund_collected', 'fines_collected',
        'loan_repayments_collected', 'loans_disbursed', 'cash_in', 'cash_out',
        'notes', 'opened_by', 'closed_at',
        'cycle_number', 'fines_to', 'place', 'agenda', 'minutes', 'cash_expected', 'cash_counted', 'repaid_to_social', 'device_key',
    ];

    protected $casts = [
        'meeting_date' => 'date',
        'closed_at' => 'datetime',
        'cash_expected' => 'decimal:2',
        'cash_counted' => 'decimal:2',
    ];

    /** A reversed meeting never happened as far as balances and reports go. */
    protected static function booted(): void
    {
        static::addGlobalScope('not_reversed', fn (Builder $query) => $query->where($query->qualifyColumn('status'), '!=', 'Reversed'));
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function opener()
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /** @return HasMany<VicobaAttendance, $this> */
    public function attendance(): HasMany
    {
        return $this->hasMany(VicobaAttendance::class, 'meeting_id');
    }

    /** What was counted, against what the records say should be in the box. */
    public function getCashDifferenceAttribute(): ?float
    {
        return $this->cash_counted === null ? null : round((float) $this->cash_counted - (float) $this->cash_expected, 2);
    }

    public function items()
    {
        return $this->hasMany(VicobaMeetingItem::class, 'meeting_id');
    }

    public function getTotalMembersPresentAttribute()
    {
        return $this->items()->where(function ($q) {
            return $q->where('shares', '>', 0)
                ->orWhere('social_fund', '>', 0)
                ->orWhere('fine', '>', 0)
                ->orWhere('loan_repayment', '>', 0)
                ->orWhere('loan_disbursed', '>', 0);
        })->count();
    }
}
