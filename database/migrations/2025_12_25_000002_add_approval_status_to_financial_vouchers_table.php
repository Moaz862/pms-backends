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
        Schema::table('financial_vouchers', function (Blueprint $table) {
            if (!Schema::hasColumn('financial_vouchers', 'approval_status')) {
                $table->enum('approval_status', ['DRAFT', 'PENDING', 'APPROVED', 'REJECTED'])->default('DRAFT')->after('status');
            }
            if (!Schema::hasColumn('financial_vouchers', 'approved_by')) {
                $table->unsignedBigInteger('approved_by')->nullable()->after('approval_status');
                $table->foreign('approved_by')->references('id')->on('users')->onDelete('set null');
            }
            if (!Schema::hasColumn('financial_vouchers', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
            if (!Schema::hasColumn('financial_vouchers', 'approval_remarks')) {
                $table->text('approval_remarks')->nullable()->after('approved_at');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('financial_vouchers', function (Blueprint $table) {
            if (Schema::hasColumn('financial_vouchers', 'approval_remarks')) {
                $table->dropColumn('approval_remarks');
            }
            if (Schema::hasColumn('financial_vouchers', 'approved_at')) {
                $table->dropColumn('approved_at');
            }
            if (Schema::hasColumn('financial_vouchers', 'approved_by')) {
                $table->dropForeign(['approved_by']);
                $table->dropColumn('approved_by');
            }
            if (Schema::hasColumn('financial_vouchers', 'approval_status')) {
                $table->dropColumn('approval_status');
            }
        });
    }
};

