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
        Schema::table('cheques', function (Blueprint $table) {
            if (!Schema::hasColumn('cheques', 'invoice_number')) {
                $table->string('invoice_number', 255)->nullable()->after('voucher_number');
            }
            if (!Schema::hasColumn('cheques', 'debit_account_id')) {
                $table->unsignedBigInteger('debit_account_id')->nullable()->after('invoice_number');
                $table->foreign('debit_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
            }
            if (!Schema::hasColumn('cheques', 'credit_account_id')) {
                $table->unsignedBigInteger('credit_account_id')->nullable()->after('debit_account_id');
                $table->foreign('credit_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cheques', function (Blueprint $table) {
            if (Schema::hasColumn('cheques', 'credit_account_id')) {
                $table->dropForeign(['credit_account_id']);
                $table->dropColumn('credit_account_id');
            }
            if (Schema::hasColumn('cheques', 'debit_account_id')) {
                $table->dropForeign(['debit_account_id']);
                $table->dropColumn('debit_account_id');
            }
            if (Schema::hasColumn('cheques', 'invoice_number')) {
                $table->dropColumn('invoice_number');
            }
        });
    }
};

