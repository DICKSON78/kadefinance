<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VicobaMeetingItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'meeting_id', 'member_id', 'client_id',
        'shares', 'share_amount', 'social_fund', 'fine',
        'loan_repayment', 'loan_disbursed', 'notes',
    ];

    public function meeting()
    {
        return $this->belongsTo(VicobaMeeting::class);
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