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
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone');
            $table->string('secondary_phone')->nullable();
            $table->enum('type', ['owner', 'tenant']);
            $table->string('vat_number')->nullable();
            $table->string('language');
            $table->string('gender')->nullable();
            $table->string('nationality')->nullable();
            $table->date('passport_expiry')->nullable();
            $table->string('visa_number')->nullable();
            $table->date('visa_expiry')->nullable();
            $table->string('marital_status')->nullable();
            $table->string('marriage_certificate')->nullable();
            $table->string('po_box')->nullable();
            $table->string('trn_number')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->integer('number_of_children')->nullable();
            $table->string('id_number')->unique();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('profile_complete')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
