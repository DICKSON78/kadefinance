<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VicobaMeeting extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'group_id', 'meeting_no', 'meeting_date', 'status',
        'shares_collected', 'social_fund_collected', 'fines_collected',
        'loan_repayments_collected', 'loans_disbursed', 'cash_in', 'cash_out',
        'notes', 'opened_by', 'closed_at',
    ];

    protected $casts = [
        'meeting_date' => 'date',
        'closed_at' => 'datetime',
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
