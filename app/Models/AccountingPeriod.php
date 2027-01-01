<?php

namespace App\Models;

use App\Exceptions\ClosedPeriodException;
use Illuminate\Database\Eloquent\Model;

class AccountingPeriod extends Model
{
    protected $fillable = [
        'name', 'start_date', 'end_date', 'status', 'notes',
        'closed_by', 'closed_at', 'institution_id', 'created_by',
    ];

    /** @throws ClosedPeriodException when the books of that date are closed. */
    public static function assertOpen(?int $institutionId, \DateTimeInterface $date): void
    {
        $period = self::withoutGlobalScopes()
            ->where('institution_id', $institutionId)
            ->whereIn('status', ['Closed', 'Locked'])
            ->whereDate('start_date', '<=', $date->format('Y-m-d'))
            ->whereDate('end_date', '>=', $date->format('Y-m-d'))
            ->first();

        $year = YearClosing::withoutGlobalScopes()->where('institution_id', $institutionId)->whereNull('reopened_at')->max('year');
        if ($year && (int) $date->format('Y') <= $year) {
            throw new ClosedPeriodException("The books of {$year} are closed. Use a later date.");
        }
        if ($period) {
            throw new ClosedPeriodException("The accounting period \"{$period->name}\" is closed. Use a date in an open period.");
        }
    }

    /** The day itself while its books are open, else the other one. */
    public static function openDay(?int $institutionId, \DateTimeInterface $day, ?\DateTimeInterface $else = null): string
    {
        try {
            self::assertOpen($institutionId, $day);
        } catch (ClosedPeriodException) {
            $day = $else ?? today();
        }

        return $day->format('Y-m-d');
    }

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'closed_at' => 'datetime',
    ];
}
