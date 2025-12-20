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
        // Add unique constraint to prevent duplicate cheques for same contract and fee item
        Schema::table('cheques', function (Blueprint $table) {
            // Add unique index to prevent duplicate fee items per contract
            $table->unique(['contract_id', 'fee_item'], 'unique_contract_fee_item');
        });

        // Add unique constraint to prevent duplicate financial vouchers
        Schema::table('financial_vouchers', function (Blueprint $table) {
            // Add unique index to prevent duplicate vouchers for same contract and fee item
            $table->unique(['contract_id', 'fee_item', 'voucher_type'], 'unique_contract_fee_voucher');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cheques', function (Blueprint $table) {
            $table->dropUnique('unique_contract_fee_item');
        });

        Schema::table('financial_vouchers', function (Blueprint $table) {
            $table->dropUnique('unique_contract_fee_voucher');
        });
    }
};
