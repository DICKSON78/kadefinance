<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The percentage of a payhead from a day on. Months before it keep the one that was in force then. */
class PayheadRate extends Model
{
    protected $table = 'payroll_payhead_rates';

    protected $fillable = ['institution_id', 'payhead_id', 'percentage_value', 'starts_on', 'created_by'];

    protected $casts = ['percentage_value' => 'float', 'starts_on' => 'date'];

    public function payhead(): BelongsTo
    {
        return $this->belongsTo(PayrollPayhead::class, 'payhead_id');
    }
}
