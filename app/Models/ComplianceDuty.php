<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something a law asks for again and again, such as training the staff every year. */
class ComplianceDuty extends Model
{
    protected $fillable = ['institution_id', 'name', 'law', 'every_months', 'next_on', 'user_id'];

    protected $casts = ['next_on' => 'date', 'every_months' => 'integer'];

    /** What the laws of Tanzania ask of a lender. Each can be changed or taken away. */
    public const USUAL = [
        ['Train every worker on money laundering', 'Anti-Money Laundering Regulations, GN 397 of 2022, regulation 24', 12],
        ['Write or renew the risk assessment', 'Anti-Money Laundering Regulations, GN 397 of 2022, regulation 3', 12],
        ['Look at the complaints policy and the poster again', 'Bank of Tanzania Guidelines on complaints, 2025, guidelines 9 and 14', 12],
        ['Train those who handle complaints', 'Bank of Tanzania Guidelines on complaints, 2025, guideline 16', 12],
        ['Publish interest, fees and charges', 'Financial Consumer Protection Regulations, GN 884 of 2019, regulation 40', 3],
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(ComplianceDutyRecord::class)->latest('done_on')->latest('id');
    }

    public function isLate(): bool
    {
        return $this->next_on->lt(today());
    }
}
