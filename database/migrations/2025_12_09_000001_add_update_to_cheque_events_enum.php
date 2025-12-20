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
        // Add 'update' to the event_type enum in cheque_events table
        DB::statement("ALTER TABLE cheque_events MODIFY COLUMN event_type ENUM('hold', 'unhold', 'bounce', 'reverse_clear', 'submit', 'clear', 'return', 'cancel', 'replace', 'partial_payment', 'created', 'handed_over', 'update') NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove 'update' from the enum (revert to previous state)
        DB::statement("ALTER TABLE cheque_events MODIFY COLUMN event_type ENUM('hold', 'unhold', 'bounce', 'reverse_clear', 'submit', 'clear', 'return', 'cancel', 'replace', 'partial_payment', 'created', 'handed_over') NOT NULL");
    }
};
