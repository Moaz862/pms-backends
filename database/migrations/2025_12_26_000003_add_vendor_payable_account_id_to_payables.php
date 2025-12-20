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
            $table->unsignedBigInteger('vendor_payable_account_id')->nullable()->after('contractor_id');
            $table->foreign('vendor_payable_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
            $table->index('vendor_payable_account_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payables', function (Blueprint $table) {
            $table->dropForeign(['vendor_payable_account_id']);
            $table->dropIndex(['vendor_payable_account_id']);
            $table->dropColumn('vendor_payable_account_id');
        });
    }
};

