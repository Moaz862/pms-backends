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
        Schema::table('journal_entries', function (Blueprint $table) {
            if (!Schema::hasColumn('journal_entries', 'source_type')) {
                $table->enum('source_type', ['CONTRACT', 'CHEQUE_CLEARED', 'CHEQUE_BOUNCED', 'MANUAL', 'PAYMENT_VOUCHER', 'RECEIPT_VOUCHER', 'PAYABLE'])->nullable()->after('contract_id');
            }
            if (!Schema::hasColumn('journal_entries', 'source_id')) {
                $table->string('source_id')->nullable()->after('source_type');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            if (Schema::hasColumn('journal_entries', 'source_id')) {
                $table->dropColumn('source_id');
            }
            if (Schema::hasColumn('journal_entries', 'source_type')) {
                $table->dropColumn('source_type');
            }
        });
    }
};
