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
        $driver = DB::getDriverName();
        
        if ($driver === 'mysql') {
            // For MySQL, we need to alter the enum column to add the new value
            DB::statement("ALTER TABLE cheque_events MODIFY COLUMN event_type ENUM('hold', 'unhold', 'bounce', 'reverse_clear', 'submit', 'clear', 'return', 'cancel', 'replace', 'partial_payment', 'created', 'handed_over') NOT NULL");
        } elseif ($driver === 'pgsql') {
            // For PostgreSQL, we need to alter the enum type
            DB::statement("ALTER TYPE cheque_event_type ADD VALUE IF NOT EXISTS 'handed_over'");
        } else {
            // For other databases, try MySQL syntax as fallback
            try {
                DB::statement("ALTER TABLE cheque_events MODIFY COLUMN event_type ENUM('hold', 'unhold', 'bounce', 'reverse_clear', 'submit', 'clear', 'return', 'cancel', 'replace', 'partial_payment', 'created', 'handed_over') NOT NULL");
            } catch (\Exception $e) {
                \Log::warning("Could not modify enum for driver: {$driver}. Error: " . $e->getMessage());
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();
        
        // Note: Removing enum values is complex and may fail if records exist
        // For safety, we'll just log a warning
        \Log::warning("Rolling back handed_over enum value. This may fail if records exist with this event_type.");
        
        if ($driver === 'mysql') {
            // This will fail if there are existing records with 'handed_over' event_type
            try {
                DB::statement("ALTER TABLE cheque_events MODIFY COLUMN event_type ENUM('hold', 'unhold', 'bounce', 'reverse_clear', 'submit', 'clear', 'return', 'cancel', 'replace', 'partial_payment', 'created') NOT NULL");
            } catch (\Exception $e) {
                \Log::error("Could not rollback enum. You may need to manually remove 'handed_over' records first. Error: " . $e->getMessage());
            }
        }
        // PostgreSQL doesn't support removing enum values easily
    }
};
