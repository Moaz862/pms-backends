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
        if (Schema::hasTable('security_deposits')) {
            return; // Table already exists
        }
        
        Schema::create('security_deposits', function (Blueprint $table) {
            $table->id();
            $table->string('deposit_number')->unique();
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('receipt_voucher_id'); // Links to financial_vouchers
            $table->decimal('original_amount', 15, 2);
            $table->decimal('current_balance', 15, 2);
            $table->decimal('total_deductions', 15, 2)->default(0);
            $table->decimal('refundable_amount', 15, 2);
            $table->enum('status', ['ACTIVE', 'REFUNDED', 'FORFEITED'])->default('ACTIVE');
            $table->unsignedBigInteger('refund_payable_id')->nullable(); // Links to payables when refunded
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            
            // Indexes
            $table->index('contract_id');
            $table->index('tenant_id');
            $table->index('receipt_voucher_id');
            $table->index('status');
            $table->index('deposit_number');
            
            // Foreign keys
            $table->foreign('contract_id')->references('id')->on('contracts')->onDelete('cascade');
            $table->foreign('tenant_id')->references('id')->on('contacts')->onDelete('cascade');
            $table->foreign('receipt_voucher_id')->references('id')->on('financial_vouchers')->onDelete('cascade');
            $table->foreign('refund_payable_id')->references('id')->on('payables')->onDelete('set null');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('updated_by')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('security_deposits');
    }
};
