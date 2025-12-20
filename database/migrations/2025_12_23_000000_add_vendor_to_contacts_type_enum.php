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
        // Get the current enum values
        $table = 'contacts';
        $column = 'type';
        
        // Add 'vendor' to the enum
        DB::statement("ALTER TABLE `$table` MODIFY COLUMN `$column` ENUM('owner', 'tenant', 'service_provider', 'contractor', 'employee', 'hr', 'technician', 'vendor') NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert to the previous enum values (warning: this might fail if there are 'vendor' records)
        $table = 'contacts';
        $column = 'type';
        
        // We can't easily remove a value from an enum if it's in use, so we'll leave it or handle it carefully
        // For now, we'll just try to revert to the list without 'vendor'
        // DB::statement("ALTER TABLE `$table` MODIFY COLUMN `$column` ENUM('owner', 'tenant', 'service_provider', 'contractor', 'employee', 'hr', 'technician') NOT NULL");
    }
};
