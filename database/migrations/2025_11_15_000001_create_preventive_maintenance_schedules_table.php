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
        if (Schema::hasTable('preventive_maintenance_schedules')) {
            return; // Table already exists
        }
        
        Schema::create('preventive_maintenance_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('schedule_number')->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('property_id')->nullable()->constrained('properties')->onDelete('set null');
            $table->uuid('unit_id')->nullable();
            $table->foreign('unit_id')->references('id')->on('units')->onDelete('set null');
            $table->string('asset_name')->nullable();
            $table->string('asset_tag')->nullable();
            $table->enum('frequency', ['daily', 'weekly', 'monthly', 'quarterly', 'bi-annual', 'annual'])->default('monthly');
            $table->date('start_date');
            $table->date('next_due_date');
            $table->date('last_completed_date')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('assigned_vendor_id')->nullable()->constrained('maintenance_vendors')->onDelete('set null');
            $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium');
            $table->enum('status', ['scheduled', 'in_progress', 'completed', 'overdue', 'paused', 'cancelled'])->default('scheduled');
            $table->integer('estimated_duration_hours')->nullable();
            $table->decimal('estimated_cost', 15, 2)->nullable();
            $table->json('checklist_items')->nullable(); // Array of checklist items
            $table->text('notes')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes
            $table->index('schedule_number');
            $table->index('status');
            $table->index('priority');
            $table->index('next_due_date');
            $table->index(['property_id', 'status']);
            $table->index('assigned_to');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('preventive_maintenance_schedules');
    }
};

