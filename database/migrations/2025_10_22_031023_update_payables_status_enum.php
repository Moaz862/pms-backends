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
        // First, update the enum to include PENDING temporarily
        DB::statement("ALTER TABLE payables MODIFY COLUMN status ENUM('DRAFT', 'APPROVED', 'PAID', 'CANCELLED', 'PENDING') DEFAULT 'DRAFT'");
        
        // Update existing records to map old statuses to new ones
        DB::table('payables')->where('status', 'DRAFT')->update(['status' => 'PENDING']);
        DB::table('payables')->where('status', 'APPROVED')->update(['status' => 'PENDING']);
        DB::table('payables')->where('status', 'CANCELLED')->update(['status' => 'PENDING']);
        
        // Now update the enum to only have PENDING and PAID
        DB::statement("ALTER TABLE payables MODIFY COLUMN status ENUM('PENDING', 'PAID') DEFAULT 'PENDING'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert to original enum
        DB::statement("ALTER TABLE payables MODIFY COLUMN status ENUM('DRAFT', 'APPROVED', 'PAID', 'CANCELLED') DEFAULT 'DRAFT'");
    }
};