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
        Schema::table('petty_cash_funds', function (Blueprint $table) {
            // Add custodian (employee who manages the fund)
            $table->unsignedBigInteger('custodian_id')->nullable()->after('fund_name');
            
            // Add GL account link
            $table->unsignedBigInteger('gl_account_id')->nullable()->after('custodian_id');
            
            // Add fund code for easy identification
            $table->string('fund_code', 20)->unique()->nullable()->after('gl_account_id');
            
            // Add location/department
            $table->string('location', 100)->nullable()->after('fund_code');
            
            // Add maximum limit
            $table->decimal('max_limit', 15, 2)->default(20000.00)->after('initial_amount');
            
            // Foreign keys
            $table->foreign('custodian_id')->references('id')->on('users')->onDelete('set null');
            $table->foreign('gl_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('petty_cash_funds', function (Blueprint $table) {
            $table->dropForeign(['custodian_id']);
            $table->dropForeign(['gl_account_id']);
            $table->dropColumn(['custodian_id', 'gl_account_id', 'fund_code', 'location', 'max_limit']);
        });
    }
};

