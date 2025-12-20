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
        Schema::table('contracts', function (Blueprint $table) {
            if (!Schema::hasColumn('contracts', 'terminated_at')) {
                $table->timestamp('terminated_at')->nullable()->after('end_date');
            }
            if (!Schema::hasColumn('contracts', 'termination_reason')) {
                $table->string('termination_reason')->nullable()->after('terminated_at');
            }
            if (!Schema::hasColumn('contracts', 'terminated_by')) {
                $table->unsignedBigInteger('terminated_by')->nullable()->after('termination_reason');
            }
        });
        
        // Add foreign key separately
        if (Schema::hasColumn('contracts', 'terminated_by')) {
            try {
                Schema::table('contracts', function (Blueprint $table) {
                    $table->foreign('terminated_by')->references('id')->on('users')->onDelete('set null');
                });
            } catch (\Exception $e) {
                // Foreign key might already exist
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropForeign(['terminated_by']);
            $table->dropColumn(['terminated_at', 'termination_reason', 'terminated_by']);
        });
    }
};