<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Coa extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'type', 'normal_balance', 'parent_id', 'is_active',
        'description', 'institution_id', 'branch_id', 'by_hand', 'section',
    ];

    protected $casts = ['is_active' => 'boolean', 'by_hand' => 'boolean'];

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function journalLines()
    {
        return $this->hasMany(JournalEntryLine::class, 'coa_id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function scopeAssets($q)
    {
        return $q->where('type', 'Asset');
    }

    public function scopeLiabilities($q)
    {
        return $q->where('type', 'Liability');
    }

    public function scopeEquity($q)
    {
        return $q->where('type', 'Equity');
    }

    public function scopeIncome($q)
    {
        return $q->where('type', 'Income');
    }

    public function scopeExpenses($q)
    {
        return $q->where('type', 'Expense');
    }
}
