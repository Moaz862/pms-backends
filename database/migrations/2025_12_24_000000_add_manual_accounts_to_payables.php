<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Add debit_account_id and credit_account_id for manual account selection
     * Remove auto-creation fields (vendor_payable_account_id, owner_account_id)
     */
    public function up(): void
    {
        Schema::table('payables', function (Blueprint $table) {
            // Add manual account selection fields
            // These will be filled by user selecting from Chart of Accounts
            
            // Note: debit_account_id and credit_account_id already exist
            // Just ensure they are properly indexed
            
            if (!Schema::hasColumn('payables', 'debit_account_id')) {
                $table->unsignedBigInteger('debit_account_id')->nullable()->after('amount');
                $table->foreign('debit_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
            }
            
            if (!Schema::hasColumn('payables', 'credit_account_id')) {
                $table->unsignedBigInteger('credit_account_id')->nullable()->after('debit_account_id');
                $table->foreign('credit_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
            }
            
            // Add description field for journal entry narrative
            if (!Schema::hasColumn('payables', 'journal_narrative')) {
                $table->text('journal_narrative')->nullable()->after('remarks');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payables', function (Blueprint $table) {
            if (Schema::hasColumn('payables', 'journal_narrative')) {
                $table->dropColumn('journal_narrative');
            }
            
            // Note: We don't drop debit_account_id and credit_account_id
            // as they might be used elsewhere
        });
    }
};

