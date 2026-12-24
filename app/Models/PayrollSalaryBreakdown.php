<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollSalaryBreakdown extends Model
{
    use HasFactory;

    protected $fillable = ['salary_id', 'payhead_id', 'payhead_name', 'type', 'amount', 'advance_id'];

    protected $casts = ['amount' => 'decimal:2'];

    public function salary()
    {
        return $this->belongsTo(PayrollSalary::class, 'salary_id');
    }

    public function advance()
    {
        return $this->belongsTo(StaffAdvance::class, 'advance_id');
    }

    public function payhead()
    {
        return $this->belongsTo(PayrollPayhead::class, 'payhead_id');
    }
}
