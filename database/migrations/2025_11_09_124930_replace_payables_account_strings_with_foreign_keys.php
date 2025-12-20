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
        Schema::table('payables', function (Blueprint $table) {
            // Add new foreign key columns (if they don't exist)
            if (!Schema::hasColumn('payables', 'debit_account_id')) {
                $table->unsignedBigInteger('debit_account_id')->nullable()->after('payment_for');
            }
            if (!Schema::hasColumn('payables', 'credit_account_id')) {
                $table->unsignedBigInteger('credit_account_id')->nullable()->after('debit_account_id');
            }
        });
        
        // Add foreign key constraints separately
        if (Schema::hasColumn('payables', 'debit_account_id')) {
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'payables'
                AND COLUMN_NAME = 'debit_account_id'
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            if (empty($foreignKeys)) {
                try {
                    Schema::table('payables', function (Blueprint $table) {
                        $table->foreign('debit_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
                    });
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        }
        
        if (Schema::hasColumn('payables', 'credit_account_id')) {
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'payables'
                AND COLUMN_NAME = 'credit_account_id'
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            if (empty($foreignKeys)) {
                try {
                    Schema::table('payables', function (Blueprint $table) {
                        $table->foreign('credit_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
                    });
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        }
        
        // Add indexes separately
        if (Schema::hasColumn('payables', 'debit_account_id')) {
            $indexes = DB::select("
                SELECT INDEX_NAME
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'payables'
                AND COLUMN_NAME = 'debit_account_id'
                AND INDEX_NAME != 'PRIMARY'
            ");
            if (empty($indexes)) {
                try {
                    Schema::table('payables', function (Blueprint $table) {
                        $table->index('debit_account_id');
                    });
                } catch (\Exception $e) {
                    // Index might already exist
                }
            }
        }
        
        if (Schema::hasColumn('payables', 'credit_account_id')) {
            $indexes = DB::select("
                SELECT INDEX_NAME
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'payables'
                AND COLUMN_NAME = 'credit_account_id'
                AND INDEX_NAME != 'PRIMARY'
            ");
            if (empty($indexes)) {
                try {
                    Schema::table('payables', function (Blueprint $table) {
                        $table->index('credit_account_id');
                    });
                } catch (\Exception $e) {
                    // Index might already exist
                }
            }
        }
        
        // Drop old string columns after data migration (if they exist)
        if (Schema::hasColumn('payables', 'debit_account') || Schema::hasColumn('payables', 'credit_account')) {
            Schema::table('payables', function (Blueprint $table) {
                if (Schema::hasColumn('payables', 'debit_account')) {
                    try {
                        $table->dropIndex(['debit_account']);
                    } catch (\Exception $e) {
                        // Index might not exist
                    }
                }
                if (Schema::hasColumn('payables', 'credit_account')) {
                    try {
                        $table->dropIndex(['credit_account']);
                    } catch (\Exception $e) {
                        // Index might not exist
                    }
                }
                $columnsToDrop = [];
                if (Schema::hasColumn('payables', 'debit_account')) {
                    $columnsToDrop[] = 'debit_account';
                }
                if (Schema::hasColumn('payables', 'credit_account')) {
                    $columnsToDrop[] = 'credit_account';
                }
                if (!empty($columnsToDrop)) {
                    $table->dropColumn($columnsToDrop);
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payables', function (Blueprint $table) {
            // Re-add string columns
            $table->string('debit_account')->nullable()->after('payment_for');
            $table->string('credit_account')->nullable()->after('debit_account');
            
            // Add indexes
            $table->index('debit_account');
            $table->index('credit_account');
        });
        
        // Drop foreign key columns
        Schema::table('payables', function (Blueprint $table) {
            $table->dropForeign(['debit_account_id']);
            $table->dropForeign(['credit_account_id']);
            $table->dropIndex(['debit_account_id']);
            $table->dropIndex(['credit_account_id']);
            $table->dropColumn(['debit_account_id', 'credit_account_id']);
        });
    }
};
