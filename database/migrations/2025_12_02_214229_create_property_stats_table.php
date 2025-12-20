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
        Schema::create('property_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained()->onDelete('cascade');
            $table->integer('total_properties')->default(0);
            $table->integer('total_units')->default(0);
            $table->integer('occupied_units')->default(0);
            $table->integer('vacant_units')->default(0);
            $table->decimal('occupancy_rate', 5, 2)->default(0);
            $table->timestamps();

            $table->index('property_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('property_stats');
    }
};
