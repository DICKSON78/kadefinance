<?php

namespace App\Services;

use App\Models\District;
use App\Models\Region;
use App\Models\Street;
use App\Models\Ward;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Loads database/data/tanzania_locations.json: region > district > [ward, postcode, [streets]].
 *
 * Mainland places and postcodes follow the national postcode list; the districts were checked against
 * the TCRA National Postcode Allocation Plan of July 2026. Zanzibar wards and shehia are those of the
 * 2022 census. Running it again adds only what is missing, so ids already on records stay valid.
 */
class LocationImporter
{
    /** @var array<string, array<string, list<array{0: string, 1: ?string, 2: list<string>}>>> */
    private array $places;

    public function __construct()
    {
        $this->places = json_decode(File::get(database_path('data/tanzania_locations.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Regions and their districts. A district name that is not in the list is no longer offered. */
    public function districts(): void
    {
        DB::transaction(function (): void {
            $listed = [];
            foreach ($this->places as $regionName => $districts) {
                $region = Region::firstOrCreate(['name' => $regionName], ['code' => strtoupper(substr($regionName, 0, 3))]);
                $known = $region->districts()->get()->keyBy(fn (District $district) => $this->key($district->name));

                foreach (array_keys($districts) as $name) {
                    $district = $known[$this->key($name)] ?? new District(['code' => strtoupper(substr($name, 0, 5)), 'region_id' => $region->id]);
                    $district->fill(['name' => $name, 'is_listed' => true])->save();
                    $listed[] = $district->id;
                }
            }
            District::whereNotIn('id', $listed)->update(['is_listed' => false]);
        });
    }

    /** Wards and streets, inside the districts. */
    public function places(): void
    {
        DB::transaction(function (): void {
            $regions = Region::pluck('id', 'name');
            $districts = District::where('is_listed', true)->get()->groupBy('region_id')->map->pluck('id', 'name');
            $wards = $streets = [];

            foreach ($this->places as $region => $list) {
                foreach ($list as $district => $rows) {
                    $districtId = $districts[$regions[$region]][$district];
                    foreach ($rows as [$name, $postcode, $names]) {
                        $wards[] = ['district_id' => $districtId, 'name' => $name, 'postcode' => $postcode];
                        $streets[$districtId.'|'.$name] = $names;
                    }
                }
            }
            foreach (array_chunk($wards, 500) as $chunk) {
                Ward::upsert($chunk, ['district_id', 'name'], ['postcode']);
            }

            $rows = [];
            foreach (Ward::get(['id', 'district_id', 'name']) as $ward) {
                foreach ($streets[$ward->district_id.'|'.$ward->name] ?? [] as $name) {
                    $rows[] = ['ward_id' => $ward->id, 'name' => $name];
                }
            }
            foreach (array_chunk($rows, 2000) as $chunk) {
                Street::insertOrIgnore($chunk);
            }
        });
    }

    private function key(string $name): string
    {
        return preg_replace('/[^a-z]/', '', strtolower($name));
    }
}
