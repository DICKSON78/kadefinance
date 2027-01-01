<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StrLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'client_id', 'reference_no', 'complainant_name', 'account_no',
        'transaction_date', 'amount', 'channel', 'reason', 'description', 'status',
        'reported_by', 'biometric', 'suspected_at', 'filed_at', 'filed_reference',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'amount' => 'decimal:2',
        'biometric' => 'array',
        'suspected_at' => 'datetime',
        'filed_at' => 'datetime',
    ];

    /** The law gives a day from the moment somebody became suspicious: Anti-Money Laundering Act, Cap. 423, section 17. */
    public const HOURS = 24;

    public function fileBy(): Carbon
    {
        return ($this->suspected_at ?? $this->created_at ?? now())->copy()->addHours(self::HOURS);
    }

    public function isLate(): bool
    {
        return $this->status !== 'Filed' && $this->fileBy()->isPast();
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
