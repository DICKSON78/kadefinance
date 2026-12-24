<?php

namespace App\Support;

use App\Models\District;
use App\Models\Region;
use App\Models\Street;
use App\Models\Ward;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** The four levels of an address, each one inside the one before it. */
class Locations
{
    public const LEVELS = [
        'region' => ['model' => Region::class, 'table' => 'regions', 'label' => 'Region', 'plural' => 'Regions'],
        'district' => ['model' => District::class, 'table' => 'districts', 'label' => 'District', 'plural' => 'Districts'],
        'ward' => ['model' => Ward::class, 'table' => 'wards', 'label' => 'Ward', 'plural' => 'Wards'],
        'street' => ['model' => Street::class, 'table' => 'streets', 'label' => 'Street, village or shehia', 'plural' => 'Streets, villages and shehia'],
    ];

    /** @return string|null The level a district, ward or street belongs to. */
    public static function parent(string $level): ?string
    {
        $levels = array_keys(self::LEVELS);

        return $levels[array_search($level, $levels, true) - 1] ?? null;
    }

    /**
     * Rules for `region_id` down to `street_id`. A place must lie inside the one chosen above it.
     *
     * @param  list<string>  $required
     * @return array<string, list<mixed>>
     */
    public static function rules(Request $request, array $required = []): array
    {
        $rules = [];
        foreach (self::LEVELS as $level => ['table' => $table]) {
            $exists = Rule::exists($table, 'id');
            if ($parent = self::parent($level)) {
                $chosen = $request->input($parent.'_id');
                $exists->where($parent.'_id', is_scalar($chosen) ? $chosen : null);
            }
            $rules[$level.'_id'] = [in_array($level, $required, true) ? 'required' : 'nullable', 'integer', $exists];
        }

        return $rules;
    }

    /**
     * What can be picked at a level.
     *
     * @param  int|null  $keep  A district taken off the list that the record at hand still has.
     * @return Collection<int, array{id: int, name: string}>
     */
    public static function options(string $level, ?int $parentId = null, ?int $keep = null): Collection
    {
        $parent = self::parent($level);
        if ($parent && ! $parentId) {
            return collect();
        }

        return self::LEVELS[$level]['model']::query()
            ->when($parent, fn (Builder $query) => $query->where($parent.'_id', $parentId))
            ->when($level === 'district', fn (Builder $query) => $query->where(fn (Builder $either) => $either->where('is_listed', true)->orWhere('id', $keep)))
            ->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name']);
    }
}
