<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Convert source_type from ENUM to VARCHAR to support PDC_RECEIVED, PDC_CLEARED, PDC_REVERSED
     */
    public function up(): void
    {
        // Use raw SQL to change ENUM to VARCHAR since doctrine/dbal has issues with ENUM
        DB::statement("ALTER TABLE journal_entries MODIFY COLUMN source_type VARCHAR(50) NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert back to ENUM if needed (will lose any non-standard values)
        DB::statement("ALTER TABLE journal_entries MODIFY COLUMN source_type ENUM('CONTRACT', 'CHEQUE_CLEARED', 'CHEQUE_BOUNCED', 'MANUAL', 'PAYMENT_VOUCHER', 'RECEIPT_VOUCHER', 'PDC_RECEIVED', 'PDC_CLEARED', 'PDC_REVERSED') NULL");
    }
};
