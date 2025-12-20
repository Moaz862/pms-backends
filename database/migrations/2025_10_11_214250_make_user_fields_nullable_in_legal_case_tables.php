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
        // Make created_by nullable in legal_case_comments
        Schema::table('legal_case_comments', function (Blueprint $table) {
            $table->unsignedBigInteger('created_by')->nullable()->change();
        });

        // Make uploaded_by nullable in legal_case_documents
        Schema::table('legal_case_documents', function (Blueprint $table) {
            $table->unsignedBigInteger('uploaded_by')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert created_by to not nullable in legal_case_comments
        Schema::table('legal_case_comments', function (Blueprint $table) {
            $table->unsignedBigInteger('created_by')->nullable(false)->change();
        });

        // Revert uploaded_by to not nullable in legal_case_documents
        Schema::table('legal_case_documents', function (Blueprint $table) {
            $table->unsignedBigInteger('uploaded_by')->nullable(false)->change();
        });
    }
};
