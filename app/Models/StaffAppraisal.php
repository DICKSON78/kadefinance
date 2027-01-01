<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How the work of one employee went in a period: goals with a weight, first marked by the employee, then by the reviewer. */
class StaffAppraisal extends Model
{
    public const MARKS = [5 => 'Excellent', 4 => 'Good', 3 => 'Meets the job', 2 => 'Below', 1 => 'Poor'];

    protected $fillable = ['institution_id', 'employee_id', 'title', 'starts_on', 'ends_on', 'goals', 'self_at', 'self_note', 'reviewer_id', 'reviewed_at', 'review_note', 'score', 'seen_at', 'answer', 'created_by'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'goals' => 'array', 'self_at' => 'datetime', 'reviewed_at' => 'datetime', 'seen_at' => 'datetime', 'score' => 'float'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function stage(): string
    {
        return match (true) {
            $this->seen_at !== null => 'Finished',
            $this->reviewed_at !== null => 'Waits for the employee',
            $this->self_at !== null => 'Waits for the review',
            default => 'Open',
        };
    }

    /** @param  string  $whose  self or mark */
    public function weighted(string $whose): ?float
    {
        $goals = collect($this->goals)->filter(fn (array $goal) => ($goal[$whose] ?? null) !== null);

        return $goals->sum('weight') > 0 ? round($goals->sum(fn (array $goal) => $goal['weight'] * $goal[$whose]) / $goals->sum('weight'), 2) : null;
    }
}
