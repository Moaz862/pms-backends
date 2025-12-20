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
        Schema::create('petty_cash_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('fund_id');
            $table->string('expense_number')->unique();
            $table->date('expense_date');
            $table->decimal('amount', 15, 2);
            $table->enum('category', [
                'OFFICE_SUPPLIES',
                'MEALS',
                'TRANSPORT',
                'UTILITIES',
                'MAINTENANCE',
                'OTHER'
            ]);
            $table->text('description');
            $table->string('receipt_number')->nullable();
            $table->string('receipt_file')->nullable();
            $table->enum('status', ['PENDING', 'APPROVED', 'REJECTED'])->default('PENDING');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            // Foreign key constraints
            $table->foreign('fund_id')->references('id')->on('petty_cash_funds');
            $table->foreign('approved_by')->references('id')->on('users');
            $table->foreign('created_by')->references('id')->on('users');
            $table->foreign('updated_by')->references('id')->on('users');

            // Indexes
            $table->index('fund_id');
            $table->index('expense_date');
            $table->index('category');
            $table->index('status');
            $table->index('created_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('petty_cash_expenses');
    }
};