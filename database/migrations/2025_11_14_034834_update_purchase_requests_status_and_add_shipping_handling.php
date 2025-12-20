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
        Schema::table('purchase_requests', function (Blueprint $table) {
            // Add shipping_handling field if it doesn't exist
            if (!Schema::hasColumn('purchase_requests', 'shipping_handling')) {
                $table->decimal('shipping_handling', 15, 2)->nullable()->default(0)->after('total_amount');
            }
        });

        // First, change the enum to allow all values temporarily
        DB::statement("ALTER TABLE purchase_requests MODIFY COLUMN status ENUM('draft', 'submitted', 'in_progress', 'completed', 'cancelled', 'pending', 'approved', 'rejected') DEFAULT 'pending'");
        
        // Update existing data to new status values
        DB::statement("UPDATE purchase_requests SET status = 'pending' WHERE status IN ('draft', 'submitted')");
        DB::statement("UPDATE purchase_requests SET status = 'rejected' WHERE status = 'cancelled'");
        DB::statement("UPDATE purchase_requests SET status = 'approved' WHERE status IN ('in_progress', 'completed')");

        // Now change enum to only allow new values
        DB::statement("ALTER TABLE purchase_requests MODIFY COLUMN status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropColumn('shipping_handling');
        });

        // Revert status enum (this is complex, so we'll just change it back)
        DB::statement("ALTER TABLE purchase_requests MODIFY COLUMN status ENUM('draft', 'submitted', 'in_progress', 'completed', 'cancelled') DEFAULT 'draft'");
    }
};
