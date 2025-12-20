<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Update the enum values to match frontend
        DB::statement("ALTER TABLE security_deposit_deductions MODIFY COLUMN deduction_type ENUM(
            'DAMAGE_REPAIR',
            'CLEANING_FEE', 
            'UNPAID_UTILITIES',
            'LATE_FEES',
            'BREACH_OF_CONTRACT',
            'OTHER'
        )");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert to original enum values
        DB::statement("ALTER TABLE security_deposit_deductions MODIFY COLUMN deduction_type ENUM(
            'MAINTENANCE',
            'DAMAGE',
            'CLEANING',
            'UNPAID_RENT',
            'PENALTY',
            'UTILITIES',
            'OTHER'
        )");
    }
};