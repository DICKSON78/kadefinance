<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Regions the first list left out, with their districts. */
    private const MISSING = [
        'Katavi' => ['Mlele', 'Mpanda', 'Tanganyika'],
        'Manyara' => ['Babati', 'Hanang', 'Kiteto', 'Mbulu', 'Simanjiro'],
        'Mara' => ['Bunda', 'Butiama', 'Musoma', 'Rorya', 'Serengeti', 'Tarime'],
        'Kaskazini Pemba' => ['Micheweni', 'Wete'],
        'Kusini Pemba' => ['Chake Chake', 'Mkoani'],
        'Kaskazini Unguja' => ['Kaskazini A', 'Kaskazini B'],
        'Kusini Unguja' => ['Kati', 'Kusini'],
        'Mjini Magharibi' => ['Magharibi', 'Mjini'],
    ];

    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->foreignId('region_id')->nullable()->constrained('regions')->nullOnDelete();
        });

        // An empty list means a new installation: the seeder fills it.
        if (DB::table('regions')->doesntExist()) {
            return;
        }

        foreach (self::MISSING as $region => $districts) {
            if (DB::table('regions')->where('name', $region)->exists()) {
                continue;
            }

            $id = DB::table('regions')->insertGetId(['name' => $region, 'code' => strtoupper(substr($region, 0, 3))]);
            DB::table('districts')->insert(array_map(fn (string $name) => ['name' => $name, 'code' => strtoupper(substr($name, 0, 5)), 'region_id' => $id], $districts));
        }
    }

    public function down(): void
    {
        Schema::table('branches', fn (Blueprint $table) => $table->dropConstrainedForeignId('region_id'));
    }
};
