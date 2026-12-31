<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shops and dealers that are paid by us for what a borrower takes.
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('sells')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('tin', 20)->nullable();
            $table->string('contact_person')->nullable();
            $table->string('address')->nullable();
            $table->string('payout_method', 20)->default('Bank');
            $table->string('payout_provider', 30)->nullable();
            $table->string('payout_account', 40)->nullable();
            $table->string('payout_name', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });

        Schema::table('loan_products', fn (Blueprint $table) => $table->string('gives', 10)->default('Any'));

        Schema::table('loans', function (Blueprint $table) {
            $table->string('gives', 10)->default('Money');
            $table->foreignId('vendor_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::create('loan_goods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 10, 2);
            $table->decimal('unit_price', 18, 2);
            $table->string('serial_no', 100)->nullable();
            $table->date('delivered_on')->nullable();
            $table->string('received_by')->nullable();
            $table->string('delivery_note')->nullable();
            $table->foreignId('delivered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('collateral_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('money_sendings', fn (Blueprint $table) => $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete());

        // What we owe a seller for the goods of a loan is one of the bills.
        Schema::table('supplier_bills', function (Blueprint $table) {
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('loan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('loan_adjustment_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supplier_bills', function (Blueprint $table) {
            $table->dropConstrainedForeignId('loan_adjustment_id');
            $table->dropConstrainedForeignId('loan_id');
            $table->dropConstrainedForeignId('vendor_id');
        });
        Schema::table('money_sendings', fn (Blueprint $table) => $table->dropConstrainedForeignId('vendor_id'));
        Schema::dropIfExists('loan_goods');
        Schema::table('loans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vendor_id');
            $table->dropColumn('gives');
        });
        Schema::table('loan_products', fn (Blueprint $table) => $table->dropColumn('gives'));
        Schema::dropIfExists('vendors');
    }
};
