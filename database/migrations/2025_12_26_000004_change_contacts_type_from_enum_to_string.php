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
        // Change type column from ENUM to VARCHAR to support dynamic contact types
        // This allows any string value, not just predefined ENUM values
        DB::statement("ALTER TABLE `contacts` MODIFY COLUMN `type` VARCHAR(50) NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert back to ENUM (with all known types)
        // Note: This might fail if there are contacts with types not in the ENUM
        DB::statement("ALTER TABLE `contacts` MODIFY COLUMN `type` ENUM('owner', 'tenant', 'service_provider', 'contractor', 'vendor', 'employee', 'hr', 'technician', 'gov_legal', 'consultant', 'services') NOT NULL");
    }
};

