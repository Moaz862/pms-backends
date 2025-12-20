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
        Schema::create('maintenance_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained()->onDelete('cascade');
            $table->integer('pending_maintenance_count')->default(0);
            $table->integer('in_progress_maintenance_count')->default(0);
            $table->integer('completed_maintenance_count')->default(0);
            $table->decimal('pending_maintenance_cost', 15, 2)->default(0);
            $table->decimal('in_progress_maintenance_cost', 15, 2)->default(0);
            $table->decimal('completed_maintenance_cost', 15, 2)->default(0);
            $table->date('next_maintenance_date')->nullable();
            $table->decimal('next_maintenance_cost', 15, 2)->nullable();
            $table->timestamps();

            $table->index('property_id');
            $table->index('next_maintenance_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('maintenance_stats');
    }
};
