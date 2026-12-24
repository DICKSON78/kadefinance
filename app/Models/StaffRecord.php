<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something worth remembering about an employee: an appraisal, a warning, training, a promotion. */
class StaffRecord extends Model
{
    public const TYPES = ['Appraisal', 'Training', 'Promotion', 'Transfer', 'Commendation', 'Verbal warning', 'Written warning', 'Hearing', 'Other'];

    protected $fillable = ['institution_id', 'employee_id', 'type', 'happened_on', 'title', 'details', 'rating', 'created_by'];

    protected $casts = ['happened_on' => 'date', 'rating' => 'integer'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
