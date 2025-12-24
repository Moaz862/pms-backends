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
        // Add indexes for properties table (owner filtering)
        if (Schema::hasTable('properties') && !$this->indexExists('properties', 'idx_properties_owner_id')) {
            Schema::table('properties', function (Blueprint $table) {
                $table->index('owner_id', 'idx_properties_owner_id');
            });
        }

        // Add indexes for contracts table (property linking)
        if (Schema::hasTable('contracts')) {
            if (!$this->indexExists('contracts', 'idx_contracts_property_id')) {
                Schema::table('contracts', function (Blueprint $table) {
                    $table->index('property_id', 'idx_contracts_property_id');
                });
            }
            if (!$this->indexExists('contracts', 'idx_contracts_property_owner')) {
                Schema::table('contracts', function (Blueprint $table) {
                    $table->index('property_owner', 'idx_contracts_property_owner');
                });
            }
        }

        // Add indexes for financial_vouchers table (receipts & payables)
        if (Schema::hasTable('financial_vouchers')) {
            if (!$this->indexExists('financial_vouchers', 'idx_financial_vouchers_contract_id')) {
                Schema::table('financial_vouchers', function (Blueprint $table) {
                    $table->index('contract_id', 'idx_financial_vouchers_contract_id');
                });
            }
            if (!$this->indexExists('financial_vouchers', 'idx_financial_vouchers_type_date')) {
                Schema::table('financial_vouchers', function (Blueprint $table) {
                    $table->index(['voucher_type', 'voucher_date'], 'idx_financial_vouchers_type_date');
                });
            }
            if (!$this->indexExists('financial_vouchers', 'idx_financial_vouchers_status')) {
                Schema::table('financial_vouchers', function (Blueprint $table) {
                    $table->index('status', 'idx_financial_vouchers_status');
                });
            }
            if (!$this->indexExists('financial_vouchers', 'idx_financial_vouchers_branch')) {
                Schema::table('financial_vouchers', function (Blueprint $table) {
                    $table->index('branch_id', 'idx_financial_vouchers_branch');
                });
            }
        }

        // Add indexes for journal_entries table
        if (Schema::hasTable('journal_entries')) {
            if (!$this->indexExists('journal_entries', 'idx_journal_entries_source')) {
                Schema::table('journal_entries', function (Blueprint $table) {
                    $table->index(['source_type', 'source_id'], 'idx_journal_entries_source');
                });
            }
            if (!$this->indexExists('journal_entries', 'idx_journal_entries_date_posted')) {
                Schema::table('journal_entries', function (Blueprint $table) {
                    $table->index(['entry_date', 'is_posted'], 'idx_journal_entries_date_posted');
                });
            }
            if (!$this->indexExists('journal_entries', 'idx_journal_entries_branch')) {
                Schema::table('journal_entries', function (Blueprint $table) {
                    $table->index('branch_id', 'idx_journal_entries_branch');
                });
            }
        }

        // Add indexes for purchase_requests table
        if (Schema::hasTable('purchase_requests')) {
            if (!$this->indexExists('purchase_requests', 'idx_purchase_requests_status')) {
                Schema::table('purchase_requests', function (Blueprint $table) {
                    $table->index('status', 'idx_purchase_requests_status');
                });
            }
            if (!$this->indexExists('purchase_requests', 'idx_purchase_requests_property')) {
                Schema::table('purchase_requests', function (Blueprint $table) {
                    $table->index('property_id', 'idx_purchase_requests_property');
                });
            }
            if (!$this->indexExists('purchase_requests', 'idx_purchase_requests_requested_by')) {
                Schema::table('purchase_requests', function (Blueprint $table) {
                    $table->index('requested_by', 'idx_purchase_requests_requested_by');
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop indexes in reverse order
        if (Schema::hasTable('purchase_requests')) {
            Schema::table('purchase_requests', function (Blueprint $table) {
                $table->dropIndex('idx_purchase_requests_requested_by');
                $table->dropIndex('idx_purchase_requests_property');
                $table->dropIndex('idx_purchase_requests_status');
            });
        }

        if (Schema::hasTable('journal_entries')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->dropIndex('idx_journal_entries_branch');
                $table->dropIndex('idx_journal_entries_date_posted');
                $table->dropIndex('idx_journal_entries_source');
            });
        }

        if (Schema::hasTable('financial_vouchers')) {
            Schema::table('financial_vouchers', function (Blueprint $table) {
                $table->dropIndex('idx_financial_vouchers_branch');
                $table->dropIndex('idx_financial_vouchers_status');
                $table->dropIndex('idx_financial_vouchers_type_date');
                $table->dropIndex('idx_financial_vouchers_contract_id');
            });
        }

        if (Schema::hasTable('contracts')) {
            Schema::table('contracts', function (Blueprint $table) {
                $table->dropIndex('idx_contracts_property_owner');
                $table->dropIndex('idx_contracts_property_id');
            });
        }

        if (Schema::hasTable('properties')) {
            Schema::table('properties', function (Blueprint $table) {
                $table->dropIndex('idx_properties_owner_id');
            });
        }
    }

    /**
     * Check if an index exists
     */
    private function indexExists(string $table, string $indexName): bool
    {
        $indexes = DB::select("
            SELECT COUNT(*) as count
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = ?
            AND INDEX_NAME = ?
        ", [$table, $indexName]);

        return $indexes[0]->count > 0;
    }
};
