<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_class_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('from_class')->nullable()->comment('Null when the loan is classed for the first time');
            $table->string('to_class');
            $table->boolean('is_worse')->default(false);
            $table->unsignedInteger('days_late')->default(0);
            $table->decimal('principal', 18, 2)->default(0)->comment('Still owed on that day');
            $table->string('reason');
            $table->date('changed_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'changed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_class_changes');
    }
};
