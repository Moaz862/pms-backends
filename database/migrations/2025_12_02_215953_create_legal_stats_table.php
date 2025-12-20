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
        Schema::create('legal_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained()->onDelete('cascade');
            $table->integer('active_legal_cases_count')->default(0);
            $table->integer('pending_legal_cases_count')->default(0);
            $table->integer('resolved_legal_cases_count')->default(0);
            $table->decimal('active_legal_cases_cost', 15, 2)->default(0);
            $table->decimal('pending_legal_cases_cost', 15, 2)->default(0);
            $table->decimal('resolved_legal_cases_cost', 15, 2)->default(0);
            $table->date('next_legal_hearing_date')->nullable();
            $table->decimal('next_legal_case_cost', 15, 2)->nullable();
            $table->timestamps();

            $table->index('property_id');
            $table->index('next_legal_hearing_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('legal_stats');
    }
};
