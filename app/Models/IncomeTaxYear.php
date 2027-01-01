<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What an institution expects to pay in corporate income tax for a year, and how the final figure was reached. */
class IncomeTaxYear extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['year' => 'integer', 'estimate' => 'float', 'adjustments' => 'array', 'allowance' => 'float', 'losses_used' => 'float', 'taxable' => 'float', 'filed_on' => 'date'];
}
