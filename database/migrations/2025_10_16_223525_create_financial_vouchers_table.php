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
        Schema::create('financial_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_number', 20)->unique();
            $table->enum('voucher_type', ['RECEIPT', 'PAYMENT']);
            $table->date('voucher_date');
            $table->string('contract_id')->nullable();
            $table->string('tenant_id')->nullable();
            $table->string('vendor_id')->nullable();
            $table->string('cheque_id')->nullable();
            $table->decimal('amount', 15, 2);
            $table->enum('payment_method', ['CASH', 'BANK_TRANSFER', 'CHEQUE']);
            $table->string('payment_reference')->nullable();
            
            // For RECEIPT vouchers
            $table->string('fee_item')->nullable();
            $table->string('receipt_from')->nullable();
            
            // For PAYMENT vouchers
            $table->string('payment_category')->nullable();
            $table->string('payment_to')->nullable();
            $table->string('invoice_number')->nullable();
            
            $table->string('property_name')->nullable();
            $table->string('unit_number')->nullable();
            $table->string('bank_account')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', ['DRAFT', 'POSTED', 'REVERSED'])->default('DRAFT');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->onDelete('set null');
            $table->index(['voucher_type', 'voucher_date']);
            $table->index(['contract_id', 'tenant_id']);
            $table->index('voucher_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('financial_vouchers');
    }
};
