<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Questions with points for each answer. The points say how likely a client is to be poor, or anything else that is measured. */
class Survey extends Model
{
    protected $fillable = ['institution_id', 'name', 'description', 'questions', 'bands', 'starts_on', 'ends_on', 'is_active', 'created_by'];

    protected $casts = ['questions' => 'array', 'bands' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];

    public function isOpen(): bool
    {
        return $this->is_active && (! $this->starts_on || $this->starts_on->lte(today())) && (! $this->ends_on || $this->ends_on->gte(today()));
    }

    /** @return array{name: string, likelihood: float|null}|null What a number of points means. */
    public function bandOf(int $score): ?array
    {
        $band = collect($this->bands)->first(fn (array $band) => $score >= $band['from'] && $score <= $band['to']);

        return $band ? ['name' => $band['name'], 'likelihood' => isset($band['likelihood']) ? (float) $band['likelihood'] : null] : null;
    }

    /** @return HasMany<SurveyReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(SurveyReply::class);
    }
}
