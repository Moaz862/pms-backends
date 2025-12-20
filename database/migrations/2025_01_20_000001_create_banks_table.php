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
        if (!Schema::hasTable('banks')) {
            Schema::create('banks', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });

            // Insert default banks
            $defaultBanks = [
                'Emirates NBD',
                'ADCB',
                'FAB',
                'DIB',
                'Mashreq Bank',
                'RAK Bank',
                'HSBC',
                'Standard Chartered',
                'Citibank',
                'Commercial Bank of Dubai',
                'National Bank of Fujairah',
                'Bank of Sharjah',
                'Other'
            ];

            foreach ($defaultBanks as $bankName) {
                DB::table('banks')->insert([
                    'name' => $bankName,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('banks');
    }
};

