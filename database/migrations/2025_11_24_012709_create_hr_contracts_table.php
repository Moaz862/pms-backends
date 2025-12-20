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
        if (Schema::hasTable('hr_contracts')) {
            return; // Table already exists
        }
        
        Schema::create('hr_contracts', function (Blueprint $table) {
            $table->id();
            $table->uuid('employee_id');
            $table->foreign('employee_id')->references('id')->on('contacts')->onDelete('cascade');
            $table->string('employee_code')->nullable(); // e.g., "EMP-001"
            $table->string('job_title')->nullable();
            $table->string('department')->nullable();
            $table->date('contract_start_date');
            $table->date('contract_end_date');
            $table->date('visa_expiry_date')->nullable();
            $table->date('emirates_id_expiry_date')->nullable();
            $table->date('passport_expiry_date')->nullable();
            $table->enum('visa_status', ['active', 'expiring_soon', 'expired', 'in_process'])->default('active');
            $table->string('nationality')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes
            $table->index('employee_id');
            $table->index('contract_start_date');
            $table->index('contract_end_date');
            $table->index('visa_status');
            $table->index('visa_expiry_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hr_contracts');
    }
};
