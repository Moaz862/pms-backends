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
        // Change payment_type ENUM to include BANK_TRANSFER
        DB::statement("ALTER TABLE payables MODIFY COLUMN payment_type ENUM('CASH', 'CHEQUE', 'BANK_TRANSFER') NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert to original ENUM values
        DB::statement("ALTER TABLE payables MODIFY COLUMN payment_type ENUM('CASH', 'CHEQUE') NOT NULL");
    }
};

