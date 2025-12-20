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
        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->string('reconciliation_number')->unique();
            $table->unsignedBigInteger('account_id'); // Chart of Account ID
            $table->date('reconciliation_date');
            $table->decimal('book_balance', 15, 2)->default(0);
            $table->decimal('bank_statement_balance', 15, 2)->default(0);
            $table->decimal('adjusted_balance', 15, 2)->default(0);
            $table->decimal('difference', 15, 2)->default(0);
            $table->enum('status', ['DRAFT', 'IN_PROGRESS', 'RECONCILED', 'DISPUTED'])->default('DRAFT');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('reconciled_by')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();

            $table->index(['account_id', 'reconciliation_date']);
            $table->index('status');
            $table->index('branch_id');
            $table->foreign('account_id')->references('id')->on('chart_of_accounts')->onDelete('restrict');
            $table->foreign('reconciled_by')->references('id')->on('users')->onDelete('set null');
        });

        // Create reconciliation items table
        Schema::create('bank_reconciliation_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reconciliation_id');
            $table->enum('item_type', ['DEPOSIT', 'WITHDRAWAL', 'FEE', 'INTEREST', 'ADJUSTMENT']);
            $table->string('reference_type')->nullable(); // FinancialVoucher, Payable, JournalEntry, etc.
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('description');
            $table->date('transaction_date');
            $table->decimal('amount', 15, 2);
            $table->enum('reconciliation_status', ['PENDING', 'RECONCILED', 'DISPUTED'])->default('PENDING');
            $table->date('reconciled_date')->nullable();
            $table->text('reconciliation_notes')->nullable();
            $table->unsignedBigInteger('reconciled_by')->nullable();
            $table->timestamps();

            $table->index(['reconciliation_id', 'reconciliation_status'], 'recon_items_recon_status_idx');
            $table->index(['reference_type', 'reference_id'], 'recon_items_ref_idx');
            $table->foreign('reconciliation_id')->references('id')->on('bank_reconciliations')->onDelete('cascade');
            $table->foreign('reconciled_by')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliation_items');
        Schema::dropIfExists('bank_reconciliations');
    }
};
