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
        Schema::create('final_settlements', function (Blueprint $table) {
            $table->id();
            $table->string('settlement_number')->unique(); // FS-YYYY-###
            
            // Contract & Tenant Info
            $table->unsignedBigInteger('contract_id');
            $table->string('contract_reference');
            $table->uuid('tenant_contact_id');
            $table->string('tenant_name');
            $table->unsignedBigInteger('property_id')->nullable();
            $table->string('property_name')->nullable();
            $table->uuid('unit_id')->nullable();
            $table->string('unit_number')->nullable();
            
            // Contract Dates
            $table->date('lease_start_date');
            $table->date('lease_end_date');
            $table->date('actual_move_out_date');
            $table->enum('settlement_type', ['NORMAL', 'EARLY_TERMINATION', 'OVERSTAY'])->default('NORMAL');
            
            // Rent Calculations
            $table->decimal('monthly_rent', 15, 2)->default(0);
            $table->decimal('total_contract_rent', 15, 2)->default(0);
            $table->decimal('rent_paid', 15, 2)->default(0);
            $table->decimal('rent_due', 15, 2)->default(0); // Calculated up to move-out
            $table->integer('days_occupied')->default(0);
            $table->decimal('prorated_rent', 15, 2)->default(0);
            
            // Early Termination
            $table->decimal('early_termination_penalty', 15, 2)->default(0);
            $table->integer('early_termination_months')->default(0); // Penalty in months of rent
            $table->integer('days_early')->default(0);
            
            // Overstay
            $table->integer('days_overstay')->default(0);
            $table->decimal('overstay_daily_rate', 15, 2)->nullable();
            $table->decimal('overstay_charges', 15, 2)->default(0);
            
            // Security Deposit
            $table->decimal('security_deposit_held', 15, 2)->default(0);
            $table->decimal('damage_deductions', 15, 2)->default(0);
            $table->decimal('cleaning_charges', 15, 2)->default(0);
            $table->decimal('inspection_deductions', 15, 2)->default(0);
            $table->decimal('other_deductions', 15, 2)->default(0);
            $table->text('deduction_notes')->nullable();
            
            // Other Charges & Adjustments
            $table->decimal('utility_charges', 15, 2)->default(0);
            $table->decimal('maintenance_charges', 15, 2)->default(0);
            $table->decimal('bounced_cheque_penalties', 15, 2)->default(0);
            $table->decimal('late_payment_penalties', 15, 2)->default(0);
            $table->decimal('other_charges', 15, 2)->default(0);
            $table->text('other_charges_notes')->nullable();
            
            // Prepaid Rent
            $table->decimal('prepaid_rent', 15, 2)->default(0); // Rent paid beyond move-out date
            
            // Final Settlement Summary
            $table->decimal('total_charges', 15, 2)->default(0); // Sum of all charges
            $table->decimal('total_deductions', 15, 2)->default(0); // Sum of all deductions from deposit
            $table->decimal('total_credits', 15, 2)->default(0); // Prepaid rent + unused deposit
            $table->decimal('net_amount', 15, 2)->default(0); // Positive = tenant owes, Negative = refund
            $table->decimal('security_deposit_refund', 15, 2)->default(0);
            
            // Status & Approval
            $table->enum('status', ['DRAFT', 'CALCULATED', 'APPROVED', 'SENT', 'ACKNOWLEDGED', 'PAID'])->default('DRAFT');
            $table->enum('payment_status', ['PENDING', 'REFUND_DUE', 'BALANCE_DUE', 'SETTLED'])->default('PENDING');
            
            // Metadata
            $table->text('calculation_notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            
            $table->timestamps();
            $table->softDeletes();
            
            // Foreign Keys
            $table->foreign('contract_id')->references('id')->on('contracts')->onDelete('cascade');
            $table->foreign('tenant_contact_id')->references('id')->on('contacts')->onDelete('cascade');
            $table->foreign('property_id')->references('id')->on('properties')->onDelete('set null');
            $table->foreign('unit_id')->references('id')->on('units')->onDelete('set null');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
            $table->foreign('approved_by')->references('id')->on('users')->onDelete('set null');
            $table->foreign('sent_by')->references('id')->on('users')->onDelete('set null');
            
            // Indexes
            $table->index('settlement_type');
            $table->index('status');
            $table->index('payment_status');
            $table->index('actual_move_out_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('final_settlements');
    }
};

