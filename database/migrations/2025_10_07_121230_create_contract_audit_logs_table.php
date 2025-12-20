<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('contract_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('contracts')->onDelete('cascade');
            $table->date('log_date');
            $table->time('log_time');
            $table->string('user_role');
            $table->string('user_name');
            $table->string('action');
            $table->text('details');
            $table->json('references')->nullable(); // Array of reference numbers
            $table->text('accounting_impact')->nullable();
            $table->enum('category', ['CONTRACT', 'PAYMENT', 'CHEQUE', 'PENALTY', 'DEPOSIT', 'MAINTENANCE', 'LEGAL']);
            $table->boolean('is_system_generated')->default(false);
            $table->timestamps();
            
            $table->index('contract_id');
            $table->index('category');
            $table->index('log_date');
            $table->index('is_system_generated');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contract_audit_logs');
    }
};
