<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** A step on the way from the first word to the application. */
class LeadStage extends Model
{
    private const START = [['New', 10], ['Contacted', 25], ['Visited', 50], ['Papers ready', 80]];

    protected $guarded = ['id'];

    protected $casts = ['chance' => 'integer', 'place' => 'integer'];

    /** @return Collection<int, self> The stages in order. An institution that has none gets the usual ones. */
    public static function of(int $institutionId): Collection
    {
        $stages = self::where('institution_id', $institutionId)->orderBy('place')->get();
        if ($stages->isEmpty()) {
            foreach (self::START as $place => [$name, $chance]) {
                self::create(['institution_id' => $institutionId, 'name' => $name, 'chance' => $chance, 'place' => $place]);
            }
            $stages = self::where('institution_id', $institutionId)->orderBy('place')->get();
        }

        return $stages;
    }
}
