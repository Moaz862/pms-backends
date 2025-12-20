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
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->string('budget_name');
            $table->enum('budget_type', ['INCOME', 'EXPENSE', 'BOTH']);
            $table->enum('period_type', ['MONTH', 'QUARTER', 'YEAR']);
            $table->year('fiscal_year');
            $table->unsignedInteger('period_number')->nullable(); // 1-12 for months, 1-4 for quarters, null for year
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedBigInteger('account_id')->nullable(); // Chart of Account ID (optional - can be general or account-specific)
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->decimal('budgeted_amount', 15, 2);
            $table->text('notes')->nullable();
            $table->enum('status', ['DRAFT', 'APPROVED', 'ACTIVE', 'CLOSED'])->default('DRAFT');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->index(['fiscal_year', 'period_type', 'period_number']);
            $table->index(['account_id', 'start_date', 'end_date']);
            $table->index('status');
            $table->index('branch_id');
            $table->foreign('account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
            $table->foreign('approved_by')->references('id')->on('users')->onDelete('set null');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('budgets');
    }
};
