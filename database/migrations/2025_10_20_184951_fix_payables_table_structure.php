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
        // Drop the existing payables table and recreate with correct structure
        Schema::dropIfExists('payables');
        
        Schema::create('payables', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_number')->unique();
            $table->string('receipt_number')->unique();
            $table->unsignedBigInteger('contractor_id');
            $table->date('payment_date');
            $table->decimal('amount', 15, 2);
            $table->enum('payment_type', ['CHEQUE', 'CASH']);
            $table->string('cheque_number')->nullable();
            $table->enum('payment_for', [
                'GENERAL',
                'BUILDING_EXPENSES',
                'OFFICE_EXPENSES',
                'ADVANCE_PAYMENT',
                'BANK_DEPOSIT',
                'OWNER_PAYMENTS',
                'PETTY_CASH_FEEDING',
                'REFUND_TO_CUSTOMER',
                'DEBT_NOTE_ADJUSTMENT',
                'ADJUSTMENT',
                'SUPPLIER_PAYMENTS',
                'CASH_FEEDING',
                'CASH_TRANSFER'
            ]);
            $table->unsignedBigInteger('property_id')->nullable();
            $table->char('unit_id', 36)->nullable(); // UUID to match units.id
            $table->string('bank_account')->nullable();
            $table->text('remarks')->nullable();
            $table->string('handed_over_to')->nullable();
            $table->enum('status', ['DRAFT', 'APPROVED', 'PAID', 'CANCELLED'])->default('DRAFT');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            
            // Indexes
            $table->index('payment_date');
            $table->index('status');
            $table->index('contractor_id');
            $table->index('receipt_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payables');
    }
};