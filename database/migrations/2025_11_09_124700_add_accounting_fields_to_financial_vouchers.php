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
        Schema::table('financial_vouchers', function (Blueprint $table) {
            // Add new accounting fields (check if they exist first)
            if (!Schema::hasColumn('financial_vouchers', 'debit_account_id')) {
                $table->unsignedBigInteger('debit_account_id')->nullable()->after('journal_entry_id');
            }
            if (!Schema::hasColumn('financial_vouchers', 'credit_account_id')) {
                $table->unsignedBigInteger('credit_account_id')->nullable()->after('debit_account_id');
            }
            if (!Schema::hasColumn('financial_vouchers', 'property_id')) {
                $table->unsignedBigInteger('property_id')->nullable()->after('credit_account_id');
            }
            if (!Schema::hasColumn('financial_vouchers', 'unit_id')) {
                $table->char('unit_id', 36)->nullable()->after('property_id'); // UUID to match units.id
            }
            if (!Schema::hasColumn('financial_vouchers', 'tenant_name')) {
                $table->string('tenant_name')->nullable()->after('unit_id');
            }
            if (!Schema::hasColumn('financial_vouchers', 'updated_by')) {
                $table->unsignedBigInteger('updated_by')->nullable()->after('created_by');
            }
            
            // Change contract_id and tenant_id from string to unsignedBigInteger
            // Note: We'll need to handle data migration separately
            // For now, we'll add new columns and migrate data later
            
        });
        
        // Add foreign keys separately to avoid issues
        if (Schema::hasColumn('financial_vouchers', 'debit_account_id')) {
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'financial_vouchers'
                AND COLUMN_NAME = 'debit_account_id'
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            if (empty($foreignKeys)) {
                try {
                    Schema::table('financial_vouchers', function (Blueprint $table) {
                        $table->foreign('debit_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
                    });
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        }
        
        if (Schema::hasColumn('financial_vouchers', 'credit_account_id')) {
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'financial_vouchers'
                AND COLUMN_NAME = 'credit_account_id'
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            if (empty($foreignKeys)) {
                try {
                    Schema::table('financial_vouchers', function (Blueprint $table) {
                        $table->foreign('credit_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
                    });
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        }
        
        if (Schema::hasColumn('financial_vouchers', 'property_id')) {
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'financial_vouchers'
                AND COLUMN_NAME = 'property_id'
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            if (empty($foreignKeys)) {
                try {
                    Schema::table('financial_vouchers', function (Blueprint $table) {
                        $table->foreign('property_id')->references('id')->on('properties')->onDelete('set null');
                    });
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        }
        
        if (Schema::hasColumn('financial_vouchers', 'unit_id')) {
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'financial_vouchers'
                AND COLUMN_NAME = 'unit_id'
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            if (empty($foreignKeys)) {
                try {
                    Schema::table('financial_vouchers', function (Blueprint $table) {
                        $table->foreign('unit_id')->references('id')->on('units')->onDelete('set null');
                    });
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        }
        
        if (Schema::hasColumn('financial_vouchers', 'updated_by')) {
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'financial_vouchers'
                AND COLUMN_NAME = 'updated_by'
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            if (empty($foreignKeys)) {
                try {
                    Schema::table('financial_vouchers', function (Blueprint $table) {
                        $table->foreign('updated_by')->references('id')->on('users')->onDelete('set null');
                    });
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        }
        
        // Add indexes separately
        if (Schema::hasColumn('financial_vouchers', 'debit_account_id')) {
            $indexes = DB::select("
                SELECT INDEX_NAME
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'financial_vouchers'
                AND COLUMN_NAME = 'debit_account_id'
                AND INDEX_NAME != 'PRIMARY'
            ");
            if (empty($indexes)) {
                try {
                    Schema::table('financial_vouchers', function (Blueprint $table) {
                        $table->index('debit_account_id');
                    });
                } catch (\Exception $e) {
                    // Index might already exist
                }
            }
        }
        
        if (Schema::hasColumn('financial_vouchers', 'credit_account_id')) {
            $indexes = DB::select("
                SELECT INDEX_NAME
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'financial_vouchers'
                AND COLUMN_NAME = 'credit_account_id'
                AND INDEX_NAME != 'PRIMARY'
            ");
            if (empty($indexes)) {
                try {
                    Schema::table('financial_vouchers', function (Blueprint $table) {
                        $table->index('credit_account_id');
                    });
                } catch (\Exception $e) {
                    // Index might already exist
                }
            }
        }
        
        if (Schema::hasColumn('financial_vouchers', 'property_id')) {
            $indexes = DB::select("
                SELECT INDEX_NAME
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'financial_vouchers'
                AND COLUMN_NAME = 'property_id'
                AND INDEX_NAME != 'PRIMARY'
            ");
            if (empty($indexes)) {
                try {
                    Schema::table('financial_vouchers', function (Blueprint $table) {
                        $table->index('property_id');
                    });
                } catch (\Exception $e) {
                    // Index might already exist
                }
            }
        }
        
        if (Schema::hasColumn('financial_vouchers', 'unit_id')) {
            $indexes = DB::select("
                SELECT INDEX_NAME
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = 'financial_vouchers'
                AND COLUMN_NAME = 'unit_id'
                AND INDEX_NAME != 'PRIMARY'
            ");
            if (empty($indexes)) {
                try {
                    Schema::table('financial_vouchers', function (Blueprint $table) {
                        $table->index('unit_id');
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
        Schema::table('financial_vouchers', function (Blueprint $table) {
            // Drop foreign keys first
            $table->dropForeign(['debit_account_id']);
            $table->dropForeign(['credit_account_id']);
            $table->dropForeign(['property_id']);
            $table->dropForeign(['unit_id']);
            $table->dropForeign(['updated_by']);
            
            // Drop indexes
            $table->dropIndex(['debit_account_id']);
            $table->dropIndex(['credit_account_id']);
            $table->dropIndex(['property_id']);
            $table->dropIndex(['unit_id']);
            
            // Drop columns
            $table->dropColumn([
                'debit_account_id',
                'credit_account_id',
                'property_id',
                'unit_id',
                'tenant_name',
                'updated_by'
            ]);
        });
    }
};
