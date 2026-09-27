<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JournalEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'journal_no', 'entry_date', 'description',
        'reference_type', 'reference_id', 'status',
        'created_by', 'approved_by', 'approved_at',
        'institution_id', 'branch_id',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'approved_at' => 'datetime',
    ];

    public function lines()
    {
        return $this->hasMany(JournalEntryLine::class, 'journal_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function isBalanced(): bool
    {
        return $this->lines->sum('debit') === $this->lines->sum('credit');
    }
}