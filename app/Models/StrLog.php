<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StrLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'client_id', 'reference_no', 'complainant_name', 'account_no',
        'transaction_date', 'amount', 'channel', 'reason', 'description', 'status',
        'reported_by', 'biometric',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'amount' => 'decimal:2',
        'biometric' => 'array',
    ];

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