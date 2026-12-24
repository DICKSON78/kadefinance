<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Community groups register as VICOBA now. Institutions already on Tier 4 keep it. */
    public function up(): void
    {
        // An empty list means a new installation: the seeder fills it.
        if (DB::table('institution_types')->doesntExist()) {
            return;
        }

        DB::table('institution_types')->where('name', 'Tier 4')->update(['is_active' => false]);
        DB::table('institution_types')->updateOrInsert(['name' => 'BIMA'], [
            'code' => 'BIMA', 'requires_bot_details' => true, 'sort_order' => 5, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('institution_types')->where('name', 'BIMA')->delete();
        DB::table('institution_types')->where('name', 'Tier 4')->update(['is_active' => true]);
    }
};
