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
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('contract_id')->unique(); // Custom contract ID (e.g., CON-2024-00001)
            $table->string('reference')->nullable();
            
            // Property Information
            $table->unsignedBigInteger('property_id')->nullable(); // Foreign key to properties table
            $table->string('property_name')->nullable();
            $table->string('property_type')->default('Residential');
            $table->text('address')->nullable();
            $table->char('unit_id', 36)->nullable(); // Foreign key to units table (UUID)
            $table->string('unit_number')->nullable();
            
            // Tenant Information
            $table->unsignedBigInteger('tenant_id')->nullable(); // Foreign key to contacts table
            $table->string('tenant_name')->nullable();
            $table->string('tenant_contact')->nullable();
            $table->string('tenant_email')->nullable();
            $table->string('tenant_id_number')->nullable();
            
            // Contract Dates
            $table->date('start_date');
            $table->date('end_date');
            
            // Financial Information
            $table->decimal('rent_amount', 15, 2)->default(0);
            $table->decimal('security_deposit', 15, 2)->default(0);
            $table->decimal('parking_fees', 15, 2)->default(0);
            $table->decimal('ejari_registration_fees', 15, 2)->default(0);
            $table->decimal('administration_fees', 15, 2)->default(0);
            $table->decimal('attestation_fees', 15, 2)->default(0);
            $table->decimal('booking_fees', 15, 2)->default(0);
            $table->decimal('guarantee_cheque', 15, 2)->default(0);
            $table->decimal('commission_fees', 15, 2)->default(0);
            $table->decimal('sewerage_fees', 15, 2)->default(0);
            $table->decimal('agent_commission', 15, 2)->default(0);
            
            // VAT
            $table->decimal('vat_percent', 5, 2)->default(0);
            
            // Payment Information
            $table->string('payment_frequency')->default('MONTHLY');
            $table->integer('number_of_installments')->default(1);
            $table->integer('fees_installments')->default(1);
            
            // Commission Information
            $table->decimal('commission_company', 15, 2)->default(0);
            $table->decimal('commission_sales_person', 15, 2)->default(0);
            $table->decimal('commission_agent', 15, 2)->default(0);
            
            // Inclusions (Boolean flags)
            $table->boolean('include_utilities')->default(false);
            $table->boolean('include_internet')->default(false);
            $table->boolean('include_cleaning')->default(false);
            $table->boolean('include_parking')->default(false);
            
            // Contract Status
            $table->enum('status', ['draft', 'active', 'expired', 'pending', 'terminated'])->default('draft');
            
            // Additional Information
            $table->text('notes')->nullable();
            $table->json('installment_schedule')->nullable(); // Store installment details as JSON
            $table->json('manual_installments')->nullable(); // Store manual installments as JSON
            $table->json('cheque_details')->nullable(); // Store cheque information as JSON
            
            // Timestamps
            $table->timestamps();
            
            // Foreign key constraints
            $table->foreign('property_id')->references('id')->on('properties')->onDelete('set null');
            $table->foreign('unit_id')->references('id')->on('units')->onDelete('set null');
            $table->foreign('tenant_id')->references('id')->on('contacts')->onDelete('set null');
            
            // Indexes for better performance
            $table->index(['status', 'created_at']);
            $table->index(['property_id', 'status']);
            $table->index(['tenant_id', 'status']);
            $table->index(['start_date', 'end_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contracts');
    }
};