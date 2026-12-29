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
        'fund', 'category', 'happened_on', 'cycle_number',
    ];

    protected $casts = ['happened_on' => 'date', 'amount' => 'decimal:2'];

    protected static function booted(): void
    {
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

    public function member()
    {
        return $this->belongsTo(VicobaMember::class, 'member_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
