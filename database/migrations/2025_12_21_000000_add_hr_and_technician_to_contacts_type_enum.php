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
        // Add 'hr' and 'technician' to the contacts type enum
        DB::statement("ALTER TABLE contacts MODIFY COLUMN type ENUM('owner', 'tenant', 'service_provider', 'contractor', 'employee', 'hr', 'technician') NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert back to previous ENUM values (remove 'hr' and 'technician')
        DB::statement("ALTER TABLE contacts MODIFY COLUMN type ENUM('owner', 'tenant', 'service_provider', 'contractor', 'employee') NOT NULL");
    }
};

