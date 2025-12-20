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
        // Create chart_of_accounts table first (referenced by other tables)
        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('account_code')->unique();
            $table->string('account_name');
            $table->enum('account_type', ['asset', 'liability', 'equity', 'revenue', 'expense']);
            $table->unsignedBigInteger('parent_account_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // Foreign key for parent account (hierarchical structure)
            $table->foreign('parent_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');

            // Indexes
            $table->index(['account_type', 'is_active']);
            $table->index('account_code');
            $table->index('parent_account_id');
        });

        // Create invoices table
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number')->unique();
            $table->string('title');
            $table->enum('status', ['draft', 'sent', 'paid', 'overdue', 'cancelled'])->default('draft');
            
            // Dates
            $table->date('issue_date');
            $table->date('due_date');
            $table->date('paid_date')->nullable();
            
            // Amounts
            $table->decimal('subtotal', 15, 2);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2);
            
            // Related entities
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->unsignedBigInteger('property_id')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            
            // Contact details
            $table->string('bill_to_name');
            $table->string('bill_to_email')->nullable();
            $table->text('bill_to_address')->nullable();
            
            // Terms and notes
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            
            // Metadata
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            // Indexes
            $table->index(['status', 'due_date']);
            $table->index(['contract_id', 'status']);
            $table->index(['tenant_id', 'status']);
            $table->index('invoice_number');
            $table->index(['issue_date', 'due_date']);
        });

        // Create invoice_items table
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id');
            $table->text('description');
            $table->decimal('quantity', 10, 2);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('discount_rate', 5, 2)->default(0);
            $table->decimal('total_amount', 15, 2);
            $table->timestamps();

            // Foreign key constraints
            $table->foreign('invoice_id')->references('id')->on('invoices')->onDelete('cascade');

            // Indexes
            $table->index('invoice_id');
        });

        // Create expenses table
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('category', ['maintenance', 'legal', 'utilities', 'insurance', 'management', 'other']);
            $table->decimal('amount', 15, 2);
            $table->enum('status', ['pending', 'approved', 'paid', 'rejected'])->default('pending');
            
            // Dates
            $table->date('expense_date');
            $table->date('due_date')->nullable();
            $table->date('paid_date')->nullable();
            
            // Related entities
            $table->unsignedBigInteger('property_id')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->unsignedBigInteger('maintenance_request_id')->nullable();
            
            // Approval workflow
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->date('approval_date')->nullable();
            
            // Payment details
            $table->enum('payment_method', ['cash', 'cheque', 'bank_transfer', 'credit_card', 'online'])->nullable();
            $table->string('receipt_number')->nullable();
            
            // Accounting
            $table->string('debit_account')->nullable();
            $table->string('credit_account')->nullable();
            
            // Attachments and notes
            $table->json('attachments')->nullable();
            $table->text('notes')->nullable();
            
            // Metadata
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            // Indexes
            $table->index(['status', 'category']);
            $table->index(['property_id', 'status']);
            $table->index(['expense_date', 'status']);
            $table->index('requested_by');
            $table->index('approved_by');
        });

        // Create security_deposits table
        Schema::create('security_deposits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contract_id');
            $table->decimal('amount', 15, 2);
            $table->enum('status', ['held', 'refunded', 'forfeited'])->default('held');
            
            // Dates
            $table->date('received_date');
            $table->date('refund_date')->nullable();
            
            // Deductions
            $table->decimal('deduction_amount', 15, 2)->default(0);
            $table->text('deduction_reason')->nullable();
            
            // Bank details
            $table->string('bank_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('cheque_number')->nullable();
            
            // Refund details
            $table->decimal('refund_amount', 15, 2)->nullable();
            $table->enum('refund_method', ['cash', 'cheque', 'bank_transfer', 'credit_card', 'online'])->nullable();
            $table->string('refund_reference')->nullable();
            
            $table->text('notes')->nullable();
            
            // Metadata
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            // Indexes
            $table->index(['contract_id', 'status']);
            $table->index(['status', 'received_date']);
        });

        // Create journal_entries table
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('entry_number')->unique();
            $table->text('description');
            $table->date('entry_date');
            $table->string('reference')->nullable();
            
            // Amounts (must balance)
            $table->decimal('total_debit', 15, 2);
            $table->decimal('total_credit', 15, 2);
            
            // Related entities
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('expense_id')->nullable();
            $table->unsignedBigInteger('contract_id')->nullable();
            
            // Status and approval
            $table->boolean('is_posted')->default(false);
            $table->timestamp('posted_date')->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            
            // Metadata
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            // Foreign key constraints
            $table->foreign('invoice_id')->references('id')->on('invoices')->onDelete('set null');
            $table->foreign('expense_id')->references('id')->on('expenses')->onDelete('set null');

            // Indexes
            $table->index(['entry_date', 'is_posted']);
            $table->index('entry_number');
            $table->index(['invoice_id', 'expense_id']);
        });

        // Create journal_entry_lines table
        Schema::create('journal_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('account_id');
            $table->string('account_code');
            $table->string('account_name');
            $table->text('description')->nullable();
            $table->decimal('debit_amount', 15, 2)->default(0);
            $table->decimal('credit_amount', 15, 2)->default(0);
            $table->timestamps();

            // Foreign key constraints
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->onDelete('cascade');
            $table->foreign('account_id')->references('id')->on('chart_of_accounts')->onDelete('restrict');

            // Indexes
            $table->index('journal_entry_id');
            $table->index('account_id');
        });

        // Create payment_vouchers table
        Schema::create('payment_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_number')->unique();
            $table->date('payment_date');
            $table->enum('payment_method', ['cash', 'cheque', 'bank_transfer', 'credit_card', 'online']);
            $table->decimal('amount', 15, 2);
            
            // Payee details
            $table->string('payee_name');
            $table->string('payee_account')->nullable();
            
            // Related entities
            $table->unsignedBigInteger('expense_id')->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('contract_id')->nullable();
            
            // Bank details
            $table->string('bank_name')->nullable();
            $table->string('cheque_number')->nullable();
            $table->string('transfer_reference')->nullable();
            
            // Approval
            $table->unsignedBigInteger('approved_by');
            $table->date('approval_date');
            
            $table->text('description');
            $table->text('notes')->nullable();
            
            // Metadata
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            // Foreign key constraints
            $table->foreign('expense_id')->references('id')->on('expenses')->onDelete('set null');
            $table->foreign('invoice_id')->references('id')->on('invoices')->onDelete('set null');

            // Indexes
            $table->index(['payment_date', 'payment_method']);
            $table->index('voucher_number');
            $table->index(['expense_id', 'invoice_id']);
        });

        // Create receipt_vouchers table
        Schema::create('receipt_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_number')->unique();
            $table->date('receipt_date');
            $table->enum('payment_method', ['cash', 'cheque', 'bank_transfer', 'credit_card', 'online']);
            $table->decimal('amount', 15, 2);
            
            // Payer details
            $table->string('payer_name');
            $table->string('payer_account')->nullable();
            
            // Related entities
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            
            // Bank details
            $table->string('bank_name')->nullable();
            $table->string('cheque_number')->nullable();
            $table->string('transfer_reference')->nullable();
            
            $table->text('description');
            $table->text('notes')->nullable();
            
            // Metadata
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            // Foreign key constraints
            $table->foreign('invoice_id')->references('id')->on('invoices')->onDelete('set null');

            // Indexes
            $table->index(['receipt_date', 'payment_method']);
            $table->index('voucher_number');
            $table->index(['invoice_id', 'contract_id', 'tenant_id']);
        });

        // Create financial_reports table
        Schema::create('financial_reports', function (Blueprint $table) {
            $table->id();
            $table->enum('report_type', ['profit_loss', 'balance_sheet', 'cashflow', 'trial_balance']);
            $table->string('title');
            $table->date('period_start');
            $table->date('period_end');
            $table->json('data'); // JSON data structure varies by report type
            $table->unsignedBigInteger('generated_by');
            $table->timestamps();

            // Indexes
            $table->index(['report_type', 'period_start', 'period_end']);
            $table->index('generated_by');
        });

        // Create financial_audit_logs table
        Schema::create('financial_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->enum('entity_type', ['invoice', 'expense', 'journal_entry', 'voucher']);
            $table->unsignedBigInteger('entity_id');
            $table->enum('action', ['created', 'updated', 'deleted', 'posted', 'approved']);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->string('user_email');
            $table->string('ip_address')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            // Indexes
            $table->index(['entity_type', 'entity_id', 'action']);
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('financial_audit_logs');
        Schema::dropIfExists('financial_reports');
        Schema::dropIfExists('receipt_vouchers');
        Schema::dropIfExists('payment_vouchers');
        Schema::dropIfExists('journal_entry_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('security_deposits');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('chart_of_accounts');
    }
};