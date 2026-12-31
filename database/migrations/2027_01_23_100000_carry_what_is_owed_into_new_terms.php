<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Interest that was already earned before the installment began, brought over from older ones.
        Schema::table('repayment_schedules', function (Blueprint $table) {
            $table->decimal('interest_brought', 15, 2)->default(0)->after('interest');
        });
        Schema::table('loan_restructures', function (Blueprint $table) {
            $table->decimal('interest_carried', 15, 2)->default(0)->after('arrears_forgiven');
            $table->decimal('charges_carried', 15, 2)->default(0)->after('interest_carried');
            $table->decimal('interest_forgiven', 15, 2)->default(0)->after('charges_carried');
            $table->decimal('charges_forgiven', 15, 2)->default(0)->after('interest_forgiven');
        });
    }

    public function down(): void
    {
        Schema::table('loan_restructures', fn (Blueprint $table) => $table->dropColumn(['interest_carried', 'charges_carried', 'interest_forgiven', 'charges_forgiven']));
        Schema::table('repayment_schedules', fn (Blueprint $table) => $table->dropColumn('interest_brought'));
    }
};
