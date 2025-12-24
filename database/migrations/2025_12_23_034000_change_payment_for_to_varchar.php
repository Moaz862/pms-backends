<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Change payment_for column from ENUM to VARCHAR to support dynamic payment categories.
     */
    public function up(): void
    {
        // Change payment_for from ENUM to VARCHAR(100)
        // This allows dynamic categories from the payment_categories table
        DB::statement("ALTER TABLE `payables` MODIFY COLUMN `payment_for` VARCHAR(100) NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert back to ENUM with original values
        DB::statement("
            ALTER TABLE `payables` 
            MODIFY COLUMN `payment_for` ENUM(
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
            ) NOT NULL
        ");
    }
};

