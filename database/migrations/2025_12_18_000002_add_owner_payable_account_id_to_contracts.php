<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Add owner_payable_account_id to track the owner's payable account for each contract.
     */
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            // Foreign key to chart_of_accounts for owner's payable account
            $table->unsignedBigInteger('owner_payable_account_id')->nullable()->after('property_id');
            
            // Add foreign key constraint
            $table->foreign('owner_payable_account_id')
                ->references('id')
                ->on('chart_of_accounts')
                ->onDelete('set null');
            
            // Add index for performance
            $table->index('owner_payable_account_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropForeign(['owner_payable_account_id']);
            $table->dropIndex(['owner_payable_account_id']);
            $table->dropColumn('owner_payable_account_id');
        });
    }
};

