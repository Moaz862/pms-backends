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
            $table->string('receipt_source_type', 50)->nullable()->after('voucher_type');
            $table->unsignedBigInteger('contact_id')->nullable()->after('tenant_id');
            $table->string('contact_type', 50)->nullable()->after('contact_id');
            $table->boolean('is_contract_linked')->default(false)->after('contract_id');
            $table->unsignedBigInteger('contract_fee_item_id')->nullable()->after('is_contract_linked');
            
            // Add indexes for better query performance
            $table->index('receipt_source_type');
            $table->index('contact_id');
            $table->index('is_contract_linked');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('financial_vouchers', function (Blueprint $table) {
            $table->dropIndex(['receipt_source_type']);
            $table->dropIndex(['contact_id']);
            $table->dropIndex(['is_contract_linked']);
            
            $table->dropColumn([
                'receipt_source_type',
                'contact_id',
                'contact_type',
                'is_contract_linked',
                'contract_fee_item_id'
            ]);
        });
    }
};
