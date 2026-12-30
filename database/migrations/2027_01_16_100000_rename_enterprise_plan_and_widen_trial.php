<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** A plan that was already changed by hand keeps what it was given. */
    public function up(): void
    {
        DB::table('plans')->where('code', 'ENTERPRISE')->where('name', 'Enterprise Bank')->update(['name' => 'Enterprise']);
        $this->moveTrialLimit(25, 50);
    }

    public function down(): void
    {
        DB::table('plans')->where('code', 'ENTERPRISE')->where('name', 'Enterprise')->update(['name' => 'Enterprise Bank']);
        $this->moveTrialLimit(50, 25);
    }

    private function moveTrialLimit(int $from, int $to): void
    {
        foreach (DB::table('plans')->where('code', 'TRIAL')->get(['id', 'features']) as $plan) {
            $features = json_decode($plan->features ?? '', true) ?: [];

            if (($features['clients_limit'] ?? null) === $from) {
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(['clients_limit' => $to] + $features)]);
            }
        }
    }
};
