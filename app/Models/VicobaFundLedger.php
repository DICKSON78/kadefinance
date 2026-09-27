<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VicobaFundLedger extends Model
{
    use HasFactory;

    protected $table = 'vicoba_fund_ledger';

    protected $fillable = [
        'institution_id', 'group_id', 'meeting_id', 'member_id', 'client_id',
        'type', 'direction', 'amount', 'note',
    ];

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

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