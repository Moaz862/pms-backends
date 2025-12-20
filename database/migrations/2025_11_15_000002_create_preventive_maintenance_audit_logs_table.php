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
        if (Schema::hasTable('preventive_maintenance_audit_logs')) {
            return; // Table already exists
        }
        
        Schema::create('preventive_maintenance_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('preventive_maintenance_schedule_id')
                ->constrained('preventive_maintenance_schedules')
                ->onDelete('cascade')
                ->name('pms_audit_logs_schedule_id_foreign');
            $table->date('log_date');
            $table->time('log_time');
            $table->string('user_name');
            $table->string('user_role')->nullable();
            $table->string('action');
            $table->text('details')->nullable();
            $table->json('references')->nullable();
            $table->string('accounting_impact')->nullable();
            $table->string('category')->default('general');
            $table->boolean('is_system_generated')->default(false);
            $table->timestamps();
            
            // Indexes
            $table->index('preventive_maintenance_schedule_id');
            $table->index('log_date');
            $table->index('action');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('preventive_maintenance_audit_logs');
    }
};

