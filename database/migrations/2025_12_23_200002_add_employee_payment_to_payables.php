<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // First, update any NULL or invalid values to 'GENERAL'
        DB::statement("UPDATE payables SET payment_for = 'GENERAL' WHERE payment_for IS NULL OR payment_for NOT IN (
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
        )");
        
        // Add EMPLOYEE_PAYMENT to payment_for ENUM
        DB::statement("ALTER TABLE payables MODIFY COLUMN payment_for ENUM(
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
            'CASH_TRANSFER',
            'EMPLOYEE_PAYMENT'
        )");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE payables MODIFY COLUMN payment_for ENUM(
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
        )");
    }
};

