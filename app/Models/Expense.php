<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    protected $fillable = [
        'amount', 'description', 'expense_type_id', 'coa_id',
        'expense_date', 'payment_method', 'payee', 'reversed_at', 'reversal_reason', 'reference_no', 'journal_id',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = ['expense_date' => 'date', 'reversed_at' => 'datetime'];

    public function account()
    {
        return $this->belongsTo(Coa::class, 'coa_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function type()
    {
        return $this->belongsTo(ExpenseType::class, 'expense_type_id');
    }
}
