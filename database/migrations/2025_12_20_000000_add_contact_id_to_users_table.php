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
        Schema::table('users', function (Blueprint $table) {
            // Add contact_id column (UUID to match contacts.id)
            if (!Schema::hasColumn('users', 'contact_id')) {
                $table->string('contact_id', 36)->nullable()->after('email');
                $table->foreign('contact_id')->references('id')->on('contacts')->onDelete('set null');
                $table->index('contact_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'contact_id')) {
                $table->dropForeign(['contact_id']);
                $table->dropIndex(['contact_id']);
                $table->dropColumn('contact_id');
            }
        });
    }
};

