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
        Schema::table('journal_entries', function (Blueprint $table) {
            // Add missing fields (if they don't exist)
            if (!Schema::hasColumn('journal_entries', 'reference_number')) {
                // Check if source_id exists, otherwise add after entry_number
                if (Schema::hasColumn('journal_entries', 'source_id')) {
            $table->string('reference_number')->nullable()->after('source_id');
                } else {
                    $table->string('reference_number')->nullable()->after('entry_number');
                }
            }
            if (!Schema::hasColumn('journal_entries', 'created_by')) {
            $table->unsignedBigInteger('created_by')->nullable()->after('notes');
            }
            if (!Schema::hasColumn('journal_entries', 'updated_by')) {
            $table->unsignedBigInteger('updated_by')->nullable()->after('created_by');
            }
            if (!Schema::hasColumn('journal_entries', 'approved_by')) {
            $table->unsignedBigInteger('approved_by')->nullable()->after('updated_by');
            }
            if (!Schema::hasColumn('journal_entries', 'approved_at')) {
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
        });
        
        // Add foreign keys separately
        if (Schema::hasColumn('journal_entries', 'created_by')) {
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'journal_entries'
                AND COLUMN_NAME = 'created_by'
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            if (empty($foreignKeys)) {
                try {
                    Schema::table('journal_entries', function (Blueprint $table) {
            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
                    });
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        }
        
        if (Schema::hasColumn('journal_entries', 'updated_by')) {
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'journal_entries'
                AND COLUMN_NAME = 'updated_by'
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            if (empty($foreignKeys)) {
                try {
                    Schema::table('journal_entries', function (Blueprint $table) {
            $table->foreign('updated_by')->references('id')->on('users')->onDelete('set null');
                    });
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        }
        
        if (Schema::hasColumn('journal_entries', 'approved_by')) {
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'journal_entries'
                AND COLUMN_NAME = 'approved_by'
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            if (empty($foreignKeys)) {
                try {
                    Schema::table('journal_entries', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('users')->onDelete('set null');
                    });
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        }
        
        // Add indexes separately
        if (Schema::hasColumn('journal_entries', 'reference_number')) {
            $indexes = DB::select("
                SELECT INDEX_NAME
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'journal_entries'
                AND COLUMN_NAME = 'reference_number'
                AND INDEX_NAME != 'PRIMARY'
            ");
            if (empty($indexes)) {
                try {
                    Schema::table('journal_entries', function (Blueprint $table) {
            $table->index('reference_number');
                    });
                } catch (\Exception $e) {
                    // Index might already exist
                }
            }
        }
        
        if (Schema::hasColumn('journal_entries', 'created_by')) {
            $indexes = DB::select("
                SELECT INDEX_NAME
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'journal_entries'
                AND COLUMN_NAME = 'created_by'
                AND INDEX_NAME != 'PRIMARY'
            ");
            if (empty($indexes)) {
                try {
                    Schema::table('journal_entries', function (Blueprint $table) {
            $table->index('created_by');
                    });
                } catch (\Exception $e) {
                    // Index might already exist
                }
            }
        }
        
        if (Schema::hasColumn('journal_entries', 'approved_by')) {
            $indexes = DB::select("
                SELECT INDEX_NAME
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'journal_entries'
                AND COLUMN_NAME = 'approved_by'
                AND INDEX_NAME != 'PRIMARY'
            ");
            if (empty($indexes)) {
                try {
                    Schema::table('journal_entries', function (Blueprint $table) {
            $table->index('approved_by');
        });
                } catch (\Exception $e) {
                    // Index might already exist
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            // Drop foreign keys first
            $table->dropForeign(['created_by']);
            $table->dropForeign(['updated_by']);
            $table->dropForeign(['approved_by']);
            
            // Drop indexes
            $table->dropIndex(['reference_number']);
            $table->dropIndex(['created_by']);
            $table->dropIndex(['approved_by']);
            
            // Drop columns
            $table->dropColumn([
                'reference_number',
                'created_by',
                'updated_by',
                'approved_by',
                'approved_at'
            ]);
        });
    }
};
