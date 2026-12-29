<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A journal that is written often, with its accounts already chosen. */
class JournalRule extends Model
{
    protected $fillable = ['institution_id', 'name', 'description', 'debit_accounts', 'credit_accounts', 'is_active'];

    protected $casts = ['debit_accounts' => 'array', 'credit_accounts' => 'array', 'is_active' => 'boolean'];
}
