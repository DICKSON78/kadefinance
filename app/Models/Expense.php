<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    protected $fillable = [
        'amount', 'description', 'expense_type_id', 'coa_id',
        'expense_date', 'payment_method', 'reference_no', 'journal_id',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = ['expense_date' => 'date'];

    public function type()
    {
        return $this->belongsTo(\App\Models\ExpenseType::class, 'expense_type_id');
    }
}
