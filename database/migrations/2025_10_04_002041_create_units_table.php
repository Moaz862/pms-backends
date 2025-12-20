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
        Schema::create('units', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary();
            
            // Foreign key to properties
            $table->unsignedBigInteger('property_id');
            $table->foreign('property_id')->references('id')->on('properties')->onDelete('cascade');
            
            // Basic unit information
            $table->string('unit_number'); // e.g., "101", "A-12", "Shop-001"
            $table->enum('type', [
                'flat', 'villa', 'shop', 'retail', 'office', 'land', 'warehouse', 'studio'
            ]);
            $table->enum('status', [
                'vacant', 'occupied', 'reserved', 'under_maintenance', 'sold', 'for_rent', 'for_sale'
            ])->default('vacant');
            
            // Physical details
            $table->decimal('area', 8, 2)->nullable(); // Square meters
            $table->integer('bedrooms')->nullable();
            $table->integer('bathrooms')->nullable();
            $table->integer('floor')->nullable();
            $table->boolean('is_furnished')->default(false);
            $table->text('description')->nullable();
            
            // Amenities (JSON array)
            $table->json('amenities')->nullable();
            
            // Financial fields
            $table->decimal('rent_amount', 12, 2)->nullable();
            $table->decimal('sale_price', 12, 2)->nullable();
            $table->decimal('service_charge', 8, 2)->nullable();
            
            // Images
            $table->string('primary_image_url')->nullable();
            
            // Status
            $table->boolean('is_active')->default(true);
            
            // Audit fields
            $table->string('created_by')->nullable();
            $table->string('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes(); // For soft delete functionality
            
            // Indexes
            $table->index(['property_id', 'unit_number']);
            $table->index(['property_id', 'status']);
            $table->index(['property_id', 'type']);
            $table->index(['status']);
            $table->index(['type']);
            $table->unique(['property_id', 'unit_number']); // Unique unit number per property
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
