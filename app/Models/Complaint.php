<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Complaint extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'client_id', 'complainant_name', 'contact', 'channel',
        'category', 'description', 'priority', 'status', 'received_at',
        'response', 'resolved_at', 'resolved_by', 'created_by',
    ];

    protected $casts = [
        'received_at' => 'date',
        'resolved_at' => 'date',
    ];

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** Bank of Tanzania: an institution resolves a complaint within 14 days of receiving it. Insurers use it as their target. */
    public const DAYS_TO_ANSWER = 14;

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['Resolved', 'Closed'], true);
    }

    public function answerBy(): Carbon
    {
        return $this->received_at->copy()->addDays(self::DAYS_TO_ANSWER);
    }

    public function isLate(): bool
    {
        return $this->isOpen() && $this->answerBy()->lt(today());
    }
}
