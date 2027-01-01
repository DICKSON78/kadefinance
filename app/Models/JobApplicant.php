<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class JobApplicant extends Model
{
    /** @var array<string, string> Stage => tone */
    public const STAGES = ['Applied' => 'gray', 'Shortlisted' => 'blue', 'Interview' => 'amber', 'Offer' => 'purple', 'Hired' => 'green', 'Not taken' => 'red'];

    protected $fillable = ['institution_id', 'job_opening_id', 'first_name', 'last_name', 'gender', 'phone', 'email', 'stage', 'interview_at', 'score', 'note', 'employee_id', 'created_by'];

    protected $casts = ['interview_at' => 'datetime', 'score' => 'integer'];

    public function opening(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class, 'job_opening_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
