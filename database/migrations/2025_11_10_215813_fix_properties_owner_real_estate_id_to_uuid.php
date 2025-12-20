<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            // Drop foreign keys first
            try {
                $table->dropForeign(['owner_id']);
            } catch (\Exception $e) {
                // Foreign key might not exist
            }
            
            try {
                $table->dropForeign(['real_estate_id']);
            } catch (\Exception $e) {
                // Foreign key might not exist
            }
            
            try {
                $table->dropForeign(['service_provider_id']);
            } catch (\Exception $e) {
                // Foreign key might not exist
            }
        });
        
        // Change column types from unsignedBigInteger to string (UUID)
        Schema::table('properties', function (Blueprint $table) {
            if (Schema::hasColumn('properties', 'owner_id')) {
                $table->string('owner_id', 36)->nullable()->change();
            }
            
            if (Schema::hasColumn('properties', 'real_estate_id')) {
                $table->string('real_estate_id', 36)->nullable()->change();
            }
            
            if (Schema::hasColumn('properties', 'service_provider_id')) {
                $table->string('service_provider_id', 36)->nullable()->change();
            }
        });
        
        // Re-add foreign keys
        Schema::table('properties', function (Blueprint $table) {
            if (Schema::hasColumn('properties', 'owner_id')) {
                try {
                    $table->foreign('owner_id')->references('id')->on('contacts')->onDelete('set null');
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
            
            if (Schema::hasColumn('properties', 'real_estate_id')) {
                try {
                    $table->foreign('real_estate_id')->references('id')->on('contacts')->onDelete('set null');
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
            
            if (Schema::hasColumn('properties', 'service_provider_id')) {
                try {
                    $table->foreign('service_provider_id')->references('id')->on('contacts')->onDelete('set null');
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            // Drop foreign keys first
            try {
                $table->dropForeign(['owner_id']);
            } catch (\Exception $e) {
                // Foreign key might not exist
            }
            
            try {
                $table->dropForeign(['real_estate_id']);
            } catch (\Exception $e) {
                // Foreign key might not exist
            }
            
            try {
                $table->dropForeign(['service_provider_id']);
            } catch (\Exception $e) {
                // Foreign key might not exist
            }
        });
        
        // Change column types back to unsignedBigInteger
        Schema::table('properties', function (Blueprint $table) {
            if (Schema::hasColumn('properties', 'owner_id')) {
                $table->unsignedBigInteger('owner_id')->nullable()->change();
            }
            
            if (Schema::hasColumn('properties', 'real_estate_id')) {
                $table->unsignedBigInteger('real_estate_id')->nullable()->change();
            }
            
            if (Schema::hasColumn('properties', 'service_provider_id')) {
                $table->unsignedBigInteger('service_provider_id')->nullable()->change();
            }
        });
        
        // Re-add foreign keys
        Schema::table('properties', function (Blueprint $table) {
            if (Schema::hasColumn('properties', 'owner_id')) {
                try {
                    $table->foreign('owner_id')->references('id')->on('contacts')->onDelete('set null');
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
            
            if (Schema::hasColumn('properties', 'real_estate_id')) {
                try {
                    $table->foreign('real_estate_id')->references('id')->on('contacts')->onDelete('set null');
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
            
            if (Schema::hasColumn('properties', 'service_provider_id')) {
                try {
                    $table->foreign('service_provider_id')->references('id')->on('contacts')->onDelete('set null');
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        });
    }
};
