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
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->string('reference')->unique()->index();
            $table->enum('type', ['residential', 'commercial', 'industrial', 'land', 'mixed_use']);
            $table->string('building_name')->nullable();
            $table->string('address');
            $table->string('city')->index();
            $table->string('state')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('country')->index();
            $table->string('plot_id')->nullable();
            $table->string('basin_no')->nullable();
            $table->decimal('total_area', 12, 2)->nullable();
            $table->decimal('built_up_area', 12, 2)->nullable();
            $table->text('description')->nullable();
            $table->string('property_type_detail')->nullable();
            $table->string('model')->nullable();
            $table->integer('year_built')->nullable();
            $table->enum('status', ['available', 'fully_occupied', 'partially_occupied', 'under_maintenance', 'under_construction', 'for_sale'])->index();
            $table->decimal('purchase_price', 12, 2)->nullable();
            $table->decimal('market_value', 12, 2)->nullable()->index();
            $table->json('amenities')->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            // Foreign key constraints
            $table->foreign('owner_id')->references('id')->on('contacts')->onDelete('set null');
            
            // Additional indexes for better query performance
            $table->index(['type', 'status']);
            $table->index(['city', 'type']);
            $table->index(['owner_id', 'status']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
