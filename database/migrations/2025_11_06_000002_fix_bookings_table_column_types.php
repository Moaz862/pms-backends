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
        // Only run if bookings table exists (in case migration was already run)
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                // Drop existing foreign keys if they exist
                $table->dropForeign(['property_id']);
                $table->dropForeign(['unit_id']);
                $table->dropForeign(['tenant_id']);
                $table->dropForeign(['owner_id']);
            });

            // Alter column types
            Schema::table('bookings', function (Blueprint $table) {
                // Change property_id from string to unsignedBigInteger
                $table->unsignedBigInteger('property_id')->nullable()->change();
                
                // unit_id should already be UUID, but ensure it's correct
                // Note: Laravel doesn't support changing to UUID directly, so we'll keep it as string if it exists
                // If it's already UUID, this won't cause issues
                
                // Change tenant_id from string to unsignedBigInteger
                $table->unsignedBigInteger('tenant_id')->nullable()->change();
                
                // Change owner_id from string to unsignedBigInteger
                $table->unsignedBigInteger('owner_id')->nullable()->change();
            });

            // Re-add foreign keys
            Schema::table('bookings', function (Blueprint $table) {
                $table->foreign('property_id')->references('id')->on('properties')->onDelete('set null');
                $table->foreign('unit_id')->references('id')->on('units')->onDelete('set null');
                $table->foreign('tenant_id')->references('id')->on('contacts')->onDelete('set null');
                $table->foreign('owner_id')->references('id')->on('contacts')->onDelete('set null');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                // Drop foreign keys
                $table->dropForeign(['property_id']);
                $table->dropForeign(['unit_id']);
                $table->dropForeign(['tenant_id']);
                $table->dropForeign(['owner_id']);
            });

            // Revert to string types
            Schema::table('bookings', function (Blueprint $table) {
                $table->string('property_id')->nullable()->change();
                $table->string('tenant_id')->nullable()->change();
                $table->string('owner_id')->nullable()->change();
            });
        }
    }
};

