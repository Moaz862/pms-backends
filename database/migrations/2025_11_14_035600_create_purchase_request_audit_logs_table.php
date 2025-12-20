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
        Schema::create('purchase_request_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained('purchase_requests')->onDelete('cascade');
            $table->date('log_date');
            $table->time('log_time');
            $table->string('user_role', 100)->nullable();
            $table->string('user_name', 100);
            $table->string('action', 100);
            $table->text('details');
            $table->json('references')->nullable();
            $table->text('accounting_impact')->nullable();
            $table->string('category', 50)->default('PURCHASE_REQUEST');
            $table->boolean('is_system_generated')->default(false);
            $table->timestamps();
            
            // Indexes
            $table->index('purchase_request_id');
            $table->index('log_date');
            $table->index('category');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_request_audit_logs');
    }
};
