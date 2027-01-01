<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VicobaLoanRepayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'group_id', 'meeting_id', 'loan_id', 'member_id',
        'client_id', 'amount', 'interest', 'paid_at', 'note', 'ledger_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => 'date',
    ];

    public function loan()
    {
        return $this->belongsTo(VicobaLoan::class, 'loan_id');
    }

    public function meeting()
    {
        return $this->belongsTo(VicobaMeeting::class, 'meeting_id');
    }

    public function member()
    {
        return $this->belongsTo(VicobaMember::class, 'member_id');
    }
}
