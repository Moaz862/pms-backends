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
        Schema::create('maintenance_vendors', function (Blueprint $table) {
            $table->id();
            $table->string('vendor_name');
            $table->string('company_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone');
            $table->string('mobile')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->default('UAE');
            $table->string('trade_license')->nullable();
            $table->string('tax_registration_number')->nullable();
            $table->enum('vendor_type', ['individual', 'company'])->default('company');
            $table->json('services_offered')->nullable(); // Array of services like 'plumbing', 'electrical', 'hvac', etc.
            $table->enum('status', ['active', 'inactive', 'blacklisted'])->default('active');
            $table->decimal('rating', 3, 2)->default(0.00); // Rating out of 5.00
            $table->text('notes')->nullable();
            $table->text('bank_details')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('emergency_contact')->nullable();
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes
            $table->index('vendor_name');
            $table->index('status');
            $table->index('phone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('maintenance_vendors');
    }
};
