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
        Schema::table('financial_vouchers', function (Blueprint $table) {
            if (!Schema::hasColumn('financial_vouchers', 'tax_amount')) {
                $table->decimal('tax_amount', 15, 2)->default(0)->after('amount');
            }

            if (!Schema::hasColumn('financial_vouchers', 'tax_fee_item')) {
                $table->enum('tax_fee_item', [
                    '1st VAT',
                    '2nd VAT',
                    '3rd VAT',
                    '4th VAT',
                    '5th VAT',
                    '6th VAT',
                    'Total VAT fees',
                ])->nullable()->after('tax_amount');
            }
        });

        Schema::table('payables', function (Blueprint $table) {
            if (!Schema::hasColumn('payables', 'tax_amount')) {
                $table->decimal('tax_amount', 15, 2)->default(0)->after('amount');
            }

            if (!Schema::hasColumn('payables', 'tax_fee_item')) {
                $table->enum('tax_fee_item', [
                    '1st VAT',
                    '2nd VAT',
                    '3rd VAT',
                    '4th VAT',
                    '5th VAT',
                    '6th VAT',
                    'Total VAT fees',
                ])->nullable()->after('tax_amount');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('financial_vouchers', function (Blueprint $table) {
            if (Schema::hasColumn('financial_vouchers', 'tax_fee_item')) {
                $table->dropColumn('tax_fee_item');
            }

            if (Schema::hasColumn('financial_vouchers', 'tax_amount')) {
                $table->dropColumn('tax_amount');
            }
        });

        Schema::table('payables', function (Blueprint $table) {
            if (Schema::hasColumn('payables', 'tax_fee_item')) {
                $table->dropColumn('tax_fee_item');
            }

            if (Schema::hasColumn('payables', 'tax_amount')) {
                $table->dropColumn('tax_amount');
            }
        });
    }
};
