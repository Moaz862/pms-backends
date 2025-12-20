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
        if (Schema::hasTable('maintenance_requests')) {
            return; // Table already exists
        }
        
        Schema::create('maintenance_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number')->unique();
            $table->foreignId('property_id')->constrained('properties')->onDelete('cascade');
            $table->uuid('unit_id')->nullable();
            $table->foreign('unit_id')->references('id')->on('units')->onDelete('set null');
            $table->foreignId('tenant_id')->nullable()->constrained('contacts')->onDelete('set null');
            $table->foreignId('contract_id')->nullable()->constrained('contracts')->onDelete('set null');
            $table->foreignId('assigned_vendor_id')->nullable()->constrained('maintenance_vendors')->onDelete('set null');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->onDelete('set null'); // Staff member
            
            $table->string('title');
            $table->text('description');
            $table->enum('category', [
                'plumbing',
                'electrical',
                'hvac',
                'appliances',
                'carpentry',
                'painting',
                'pest_control',
                'cleaning',
                'landscaping',
                'security',
                'general',
                'other'
            ])->default('general');
            
            $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium');
            $table->enum('status', [
                'pending',
                'assigned',
                'in_progress',
                'on_hold',
                'completed',
                'cancelled',
                'rejected'
            ])->default('pending');
            
            $table->enum('request_type', ['tenant', 'landlord', 'internal', 'inspection'])->default('tenant');
            $table->date('requested_date');
            $table->date('scheduled_date')->nullable();
            $table->date('completed_date')->nullable();
            $table->time('preferred_time')->nullable();
            
            $table->decimal('estimated_cost', 10, 2)->nullable();
            $table->decimal('actual_cost', 10, 2)->nullable();
            $table->string('currency')->default('AED');
            
            $table->json('attachments')->nullable(); // File paths/URLs
            $table->text('tenant_notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->text('resolution_notes')->nullable();
            
            $table->boolean('requires_tenant_access')->default(true);
            $table->boolean('is_emergency')->default(false);
            $table->boolean('is_recurring')->default(false);
            $table->string('recurring_frequency')->nullable(); // weekly, monthly, quarterly, yearly
            
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes
            $table->index('request_number');
            $table->index('status');
            $table->index('priority');
            $table->index('category');
            $table->index('requested_date');
            $table->index(['property_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('maintenance_requests');
    }
};
