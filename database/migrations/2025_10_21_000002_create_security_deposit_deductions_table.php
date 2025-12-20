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
        Schema::create('security_deposit_deductions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('deposit_id');
            $table->string('deduction_number')->unique();
            $table->enum('deduction_type', [
                'MAINTENANCE',
                'DAMAGE',
                'CLEANING',
                'UNPAID_RENT',
                'PENALTY',
                'UTILITIES',
                'OTHER'
            ]);
            $table->decimal('amount', 15, 2);
            $table->text('reason');
            $table->unsignedBigInteger('maintenance_request_id')->nullable();
            $table->unsignedBigInteger('related_payable_id')->nullable(); // Links to payables
            $table->enum('status', ['PENDING', 'APPROVED', 'REJECTED'])->default('PENDING');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_notes')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            
            // Indexes
            $table->index('deposit_id');
            $table->index('deduction_type');
            $table->index('status');
            $table->index('deduction_number');
            $table->index('related_payable_id');
            
            // Foreign keys
            $table->foreign('deposit_id')->references('id')->on('security_deposits')->onDelete('cascade');
            $table->foreign('maintenance_request_id')->references('id')->on('maintenance_requests')->onDelete('set null');
            $table->foreign('related_payable_id')->references('id')->on('payables')->onDelete('set null');
            $table->foreign('approved_by')->references('id')->on('users')->onDelete('set null');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('updated_by')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('security_deposit_deductions');
    }
};
