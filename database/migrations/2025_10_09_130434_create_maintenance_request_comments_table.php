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
        Schema::create('maintenance_request_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_request_id')->constrained('maintenance_requests')->onDelete('cascade');
            $table->text('comment');
            $table->enum('comment_type', ['note', 'status_change', 'cost_update', 'vendor_update', 'general'])->default('general');
            $table->foreignId('commented_by')->nullable()->constrained('users')->onDelete('set null');
            $table->boolean('is_internal')->default(false);
            $table->timestamps();
            
            $table->index(['maintenance_request_id', 'created_at'], 'mrc_request_date_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('maintenance_request_comments');
    }
};
