<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds branch_id to finance_audit_logs for branch-specific audit tracking.
     */
    public function up(): void
    {
        Schema::table('finance_audit_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('finance_audit_logs', 'branch_id')) {
                $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->onDelete('set null');
                $table->index('branch_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('finance_audit_logs', function (Blueprint $table) {
            if (Schema::hasColumn('finance_audit_logs', 'branch_id')) {
                $table->dropForeign(['branch_id']);
                $table->dropColumn('branch_id');
            }
        });
    }
};
