<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Adds:
     * 1. Payable Items table (Multi-Units support)
     * 2. Approval workflow fields
     * 3. Invoice/Contract linking fields
     */
    public function up(): void
    {
        // 1. Add approval and linking fields to payables table
        Schema::table('payables', function (Blueprint $table) {
            // Approval Workflow Fields
            if (!Schema::hasColumn('payables', 'approval_status')) {
                $table->enum('approval_status', ['DRAFT', 'PENDING_APPROVAL', 'APPROVED', 'REJECTED'])
                    ->default('DRAFT')
                    ->after('status');
            }
            if (!Schema::hasColumn('payables', 'approved_by')) {
                $table->unsignedBigInteger('approved_by')->nullable()->after('approval_status');
            }
            if (!Schema::hasColumn('payables', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
            if (!Schema::hasColumn('payables', 'approval_remarks')) {
                $table->text('approval_remarks')->nullable()->after('approved_at');
            }
            
            // Invoice/Contract Linking Fields
            if (!Schema::hasColumn('payables', 'invoice_id')) {
                $table->unsignedBigInteger('invoice_id')->nullable()->after('approval_remarks');
            }
            if (!Schema::hasColumn('payables', 'invoice_number')) {
                $table->string('invoice_number', 100)->nullable()->after('invoice_id');
            }
            if (!Schema::hasColumn('payables', 'contract_id')) {
                $table->unsignedBigInteger('contract_id')->nullable()->after('invoice_number');
            }
            
            // Flag for multi-unit payments
            if (!Schema::hasColumn('payables', 'is_multi_unit')) {
                $table->boolean('is_multi_unit')->default(false)->after('contract_id');
            }
        });

        // Add foreign keys separately to handle existing data
        Schema::table('payables', function (Blueprint $table) {
            if (Schema::hasColumn('payables', 'approved_by')) {
                try {
                    $table->foreign('approved_by')->references('id')->on('users')->onDelete('set null');
                } catch (\Exception $e) {
                    // Foreign key may already exist
                }
            }
            if (Schema::hasColumn('payables', 'contract_id')) {
                try {
                    $table->foreign('contract_id')->references('id')->on('contracts')->onDelete('set null');
                } catch (\Exception $e) {
                    // Foreign key may already exist
                }
            }
        });

        // 2. Create payable_items table for Multi-Units support
        if (!Schema::hasTable('payable_items')) {
            Schema::create('payable_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('payable_id');
                
                // Account information
                $table->unsignedBigInteger('account_id')->nullable();
                $table->string('account_code', 50)->nullable();
                $table->string('account_name', 255)->nullable();
                
                // Amount for this line item
                $table->decimal('amount', 15, 2);
                
                // Property/Unit linking
                $table->unsignedBigInteger('property_id')->nullable();
                $table->char('unit_id', 36)->nullable();
                
                // Invoice/Contract/Receipt linking per line item
                $table->string('invoice_number', 100)->nullable();
                $table->unsignedBigInteger('contract_id')->nullable();
                $table->string('receipt_number', 100)->nullable();
                
                // Fee item type (from old system)
                $table->string('fee_item', 100)->nullable();
                
                // Description/Remarks for this line
                $table->text('description')->nullable();
                
                // Sequence for ordering
                $table->integer('sequence')->default(0);
                
                $table->timestamps();
                
                // Foreign keys
                $table->foreign('payable_id')->references('id')->on('payables')->onDelete('cascade');
                $table->foreign('account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
                $table->foreign('property_id')->references('id')->on('properties')->onDelete('set null');
                $table->foreign('unit_id')->references('id')->on('units')->onDelete('set null');
                $table->foreign('contract_id')->references('id')->on('contracts')->onDelete('set null');
                
                // Indexes
                $table->index('payable_id');
                $table->index(['property_id', 'unit_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop payable_items table
        Schema::dropIfExists('payable_items');
        
        // Remove columns from payables table
        Schema::table('payables', function (Blueprint $table) {
            // Drop foreign keys first (ignore if they don't exist)
            try {
                $table->dropForeign(['approved_by']);
            } catch (\Exception $e) {}
            try {
                $table->dropForeign(['contract_id']);
            } catch (\Exception $e) {}
            
            // Drop columns
            $columns = ['approval_status', 'approved_by', 'approved_at', 'approval_remarks', 
                       'invoice_id', 'invoice_number', 'contract_id', 'is_multi_unit'];
            foreach ($columns as $column) {
                if (Schema::hasColumn('payables', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
