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
        // Add contact_type_id column to contacts table
        Schema::table('contacts', function (Blueprint $table) {
            $table->unsignedBigInteger('contact_type_id')->nullable()->after('type');
            $table->foreign('contact_type_id')->references('id')->on('contact_types')->onDelete('set null');
            $table->index('contact_type_id');
        });

        // Migrate existing enum values to contact_types table
        // This assumes contact_types table has been seeded first
        $typeMapping = [
            'owner' => 'owner',
            'tenant' => 'tenant',
            'service_provider' => 'service_provider',
            'contractor' => 'contractor',
            'vendor' => 'vendor',
            'employee' => 'employee',
            'hr' => 'hr',
            'technician' => 'technician',
        ];

        foreach ($typeMapping as $enumValue => $code) {
            $contactType = DB::table('contact_types')->where('code', $code)->first();
            if ($contactType) {
                DB::table('contacts')
                    ->where('type', $enumValue)
                    ->update(['contact_type_id' => $contactType->id]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropForeign(['contact_type_id']);
            $table->dropIndex(['contact_type_id']);
            $table->dropColumn('contact_type_id');
        });
    }
};

