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
        // Add composite index for optimized balance calculation queries
        // This index will speed up the JOIN query in getChartOfAccounts
        
        // Check if index already exists before adding
        $indexExists = DB::select("
            SELECT COUNT(*) as count
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'journal_entry_lines'
            AND INDEX_NAME = 'idx_account_performance'
        ");
        
        if ($indexExists[0]->count == 0) {
            DB::statement('CREATE INDEX idx_account_performance ON journal_entry_lines (account_id, journal_entry_id)');
        }
        
        // Add index on is_posted for journal_entries if it doesn't exist
        $isPostedIndexExists = DB::select("
            SELECT COUNT(*) as count
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'journal_entries'
            AND INDEX_NAME = 'idx_is_posted'
        ");
        
        if ($isPostedIndexExists[0]->count == 0) {
            DB::statement('CREATE INDEX idx_is_posted ON journal_entries (is_posted)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop the performance indexes
        Schema::table('journal_entry_lines', function (Blueprint $table) {
            $table->dropIndex('idx_account_performance');
        });
        
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropIndex('idx_is_posted');
        });
    }
};
