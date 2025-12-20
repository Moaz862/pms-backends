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
        // Create payment_plans table first
        Schema::create('payment_plans', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['cash', 'one_cheque', 'three_cheques', 'four_cheques', 'six_cheques', 'twelve_cheques', 'custom'])
                ->default('cash');
            $table->unsignedBigInteger('contract_id');
            $table->string('contract_reference')->nullable();
            $table->decimal('total_amount', 15, 2);
            $table->date('start_date');
            $table->date('end_date');
            $table->integer('number_of_cheques')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            // Indexes
            $table->index(['contract_id', 'type']);
            $table->index('contract_reference');
        });

        // Create cheques table
        Schema::create('cheques', function (Blueprint $table) {
            $table->id();
            $table->string('cheque_number');
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('AED');
            $table->string('method')->nullable();

            // Dates
            $table->date('issue_date')->nullable();
            $table->date('issued_date')->nullable(); // Legacy field for compatibility
            $table->date('due_date');
            $table->date('submission_date')->nullable();
            $table->date('deposit_date')->nullable();
            $table->date('clearance_date')->nullable();
            $table->date('bounce_date')->nullable();
            $table->date('return_date')->nullable();
            $table->timestamp('status_date')->nullable();

            // Bank details
            $table->string('bank_name');
            $table->string('account_number')->nullable();

            // Status
            $table->enum('status', [
                'new', 'submitted', 'cleared', 'bounced', 'on_hold', 'cancelled',
                // Legacy statuses for backward compatibility
                'pending', 'returned', 'deposited', 'replaced', 'hold_cheque', 
                'unhold_cheque', 'change_date', 'change_bank', 'change_number'
            ])->default('new');

            // Additional fields
            $table->string('receipt')->nullable();
            $table->string('received_from')->nullable();
            $table->string('fee_item')->nullable();
            $table->string('pay_to')->nullable(); // Owner name
            $table->text('replaced')->nullable(); // Replacement information

            // Foreign keys and links
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->string('contract_reference')->nullable();
            $table->unsignedBigInteger('property_id')->nullable();
            $table->string('property_name')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->string('unit_number')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('tenant_name')->nullable();
            $table->unsignedBigInteger('payment_plan_id')->nullable();

            // Replacement chain
            $table->unsignedBigInteger('replaced_by_cheque_id')->nullable();
            $table->enum('replacement_status', ['pending', 'partial', 'replaced'])->nullable();
            $table->decimal('partial_paid_amount', 15, 2)->default(0);

            // Notes and metadata
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();

            // Voucher information for cleared cheques
            $table->string('voucher_number')->nullable();
            $table->integer('processing_days')->nullable();

            // Operational flags
            $table->boolean('is_on_hold')->default(false);
            $table->text('hold_reason')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->text('return_reason')->nullable();
            $table->text('reverse_reason')->nullable();
            $table->text('bounce_reason')->nullable(); // Legacy field

            // UI/Reporting helpers
            $table->string('tenant_status')->nullable();

            $table->timestamps();

            // Foreign key constraints
            $table->foreign('payment_plan_id')->references('id')->on('payment_plans')->onDelete('set null');
            $table->foreign('replaced_by_cheque_id')->references('id')->on('cheques')->onDelete('set null');

            // Indexes for performance
            $table->index(['status', 'due_date']);
            $table->index(['contract_id', 'status']);
            $table->index(['tenant_id', 'status']);
            $table->index(['cheque_number', 'bank_name']);
            $table->index('due_date');
            $table->index(['property_id', 'unit_id']);
            $table->index('payment_plan_id');
        });

        // Create cheque_events table for audit trail
        Schema::create('cheque_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cheque_id');
            $table->enum('event_type', [
                'hold', 'unhold', 'bounce', 'reverse_clear', 'submit', 
                'clear', 'return', 'cancel', 'replace'
            ]);
            $table->timestamp('timestamp');
            $table->unsignedBigInteger('user_id');
            $table->string('user_name');
            $table->text('remarks')->nullable();
            $table->timestamps();

            // Foreign key constraints
            $table->foreign('cheque_id')->references('id')->on('cheques')->onDelete('cascade');

            // Indexes
            $table->index(['cheque_id', 'timestamp']);
            $table->index(['event_type', 'timestamp']);
            $table->index('user_id');
        });

        // Create cheque_vouchers table for accounting entries
        Schema::create('cheque_vouchers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cheque_id');
            $table->string('voucher_number')->unique();
            $table->decimal('amount', 15, 2);
            $table->string('debit_account');
            $table->string('credit_account');
            $table->text('description')->nullable();
            $table->date('posting_date');
            $table->boolean('is_reversed')->default(false);
            $table->timestamps();

            // Foreign key constraints
            $table->foreign('cheque_id')->references('id')->on('cheques')->onDelete('cascade');

            // Indexes
            $table->index(['cheque_id', 'posting_date']);
            $table->index('voucher_number');
            $table->index('posting_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cheque_vouchers');
        Schema::dropIfExists('cheque_events');
        Schema::dropIfExists('cheques');
        Schema::dropIfExists('payment_plans');
    }
};