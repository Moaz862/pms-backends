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
        Schema::table('payables', function (Blueprint $table) {
            // Add debit/credit tracking columns
            $table->string('debit_account')->nullable()->after('payment_for');
            $table->string('credit_account')->nullable()->after('debit_account');
            $table->decimal('debit_amount', 15, 2)->nullable()->after('credit_account');
            $table->decimal('credit_amount', 15, 2)->nullable()->after('debit_amount');
            $table->unsignedBigInteger('journal_entry_id')->nullable()->after('credit_amount');
            
            // Add indexes for better performance
            $table->index('debit_account');
            $table->index('credit_account');
            $table->index('journal_entry_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payables', function (Blueprint $table) {
            $table->dropIndex(['debit_account']);
            $table->dropIndex(['credit_account']);
            $table->dropIndex(['journal_entry_id']);
            
            $table->dropColumn([
                'debit_account',
                'credit_account', 
                'debit_amount',
                'credit_amount',
                'journal_entry_id'
            ]);
        });
    }
};