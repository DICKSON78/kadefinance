<?php

use App\Support\ChartOfAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Registration only ever created the director role and never gave an
     * institution a chart of accounts. Both only add what is missing.
     */
    public function up(): void
    {
        $roles = [
            'super_admin' => 'Super Admin',
            'director' => 'Director',
            'loan_officer' => 'Loan Officer',
            'cashier' => 'Cashier',
            'accountant' => 'Accountant',
        ];

        foreach ($roles as $code => $name) {
            DB::table('roles')->insertOrIgnore([
                'code' => $code,
                'name' => $name,
                'is_system' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (DB::table('institutions')->orderBy('id')->pluck('id') as $institutionId) {
            ChartOfAccounts::ensureFor($institutionId);
        }
    }

    /**
     * Left empty on purpose: users and journals may already reference these rows.
     */
    public function down(): void {}
};
