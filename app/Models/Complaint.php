<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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
}