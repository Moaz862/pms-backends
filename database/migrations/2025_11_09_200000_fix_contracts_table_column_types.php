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
        // Only run if contracts table exists
        if (Schema::hasTable('contracts')) {
            // First, handle any non-numeric property_id values
            // Convert string IDs to integers if they're numeric, otherwise set to null
            DB::statement("UPDATE contracts SET property_id = NULL WHERE property_id IS NOT NULL AND property_id NOT REGEXP '^[0-9]+$'");
            DB::statement("UPDATE contracts SET property_id = CAST(property_id AS UNSIGNED) WHERE property_id IS NOT NULL AND property_id REGEXP '^[0-9]+$'");
            
            // unit_id should be UUID (char(36)), so validate UUID format
            // If it's not a valid UUID format, set to null
            DB::statement("UPDATE contracts SET unit_id = NULL WHERE unit_id IS NOT NULL AND unit_id NOT REGEXP '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$'");
            
            // tenant_id should be unsignedBigInteger (contacts.id is bigint)
            DB::statement("UPDATE contracts SET tenant_id = NULL WHERE tenant_id IS NOT NULL AND tenant_id NOT REGEXP '^[0-9]+$'");
            DB::statement("UPDATE contracts SET tenant_id = CAST(tenant_id AS UNSIGNED) WHERE tenant_id IS NOT NULL AND tenant_id REGEXP '^[0-9]+$'");

            // Drop existing foreign keys if they exist
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME 
                FROM information_schema.KEY_COLUMN_USAGE 
                WHERE TABLE_SCHEMA = DATABASE() 
                AND TABLE_NAME = 'contracts' 
                AND REFERENCED_TABLE_NAME IS NOT NULL
                AND COLUMN_NAME IN ('property_id', 'unit_id', 'tenant_id')
            ");
            
            foreach ($foreignKeys as $fk) {
                $constraintName = $fk->CONSTRAINT_NAME;
                DB::statement("ALTER TABLE contracts DROP FOREIGN KEY `{$constraintName}`");
            }

            // Alter column types
            Schema::table('contracts', function (Blueprint $table) {
                // Change property_id from string to unsignedBigInteger (properties.id is bigint)
                $table->unsignedBigInteger('property_id')->nullable()->change();
                
                // Change unit_id from string to char(36) UUID (units.id is UUID)
                $table->char('unit_id', 36)->nullable()->change();
                
                // Change tenant_id from string to unsignedBigInteger (contacts.id is bigint)
                $table->unsignedBigInteger('tenant_id')->nullable()->change();
            });

            // Re-add foreign keys
            Schema::table('contracts', function (Blueprint $table) {
                $table->foreign('property_id')->references('id')->on('properties')->onDelete('set null');
                $table->foreign('unit_id')->references('id')->on('units')->onDelete('set null');
                $table->foreign('tenant_id')->references('id')->on('contacts')->onDelete('set null');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('contracts')) {
            // Drop existing foreign keys if they exist
            $foreignKeys = DB::select("
                SELECT CONSTRAINT_NAME 
                FROM information_schema.KEY_COLUMN_USAGE 
                WHERE TABLE_SCHEMA = DATABASE() 
                AND TABLE_NAME = 'contracts' 
                AND REFERENCED_TABLE_NAME IS NOT NULL
                AND COLUMN_NAME IN ('property_id', 'unit_id', 'tenant_id')
            ");
            
            foreach ($foreignKeys as $fk) {
                $constraintName = $fk->CONSTRAINT_NAME;
                DB::statement("ALTER TABLE contracts DROP FOREIGN KEY `{$constraintName}`");
            }

            // Revert to string types
            Schema::table('contracts', function (Blueprint $table) {
                $table->string('property_id')->nullable()->change();
                $table->string('unit_id')->nullable()->change(); // Keep as string for UUID
                $table->string('tenant_id')->nullable()->change();
            });
        }
    }
};

