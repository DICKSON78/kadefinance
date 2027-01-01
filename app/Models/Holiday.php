<?php

namespace App\Models;

use App\Services\Payroll;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Days on which nothing falls due, for the whole institution or for one branch. */
class Holiday extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date'];

    protected static function booted(): void
    {
        // Nobody loses a day's pay for a holiday, so the salaries still in draft follow.
        $refresh = fn (self $holiday) => Tenant::runAs($holiday->institution_id, fn () => app(Payroll::class)->refreshDrafts());
        static::saved($refresh);
        static::deleted($refresh);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
