<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\Models\City;
use App\Models\Property;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Populate city_id for existing properties based on city name
        $properties = Property::whereNull('city_id')->get();
        
        $updated = 0;
        $notFound = [];
        
        foreach ($properties as $property) {
            if ($property->city) {
                // Try to find city by name (case-insensitive)
                $city = City::whereRaw('LOWER(name) = LOWER(?)', [$property->city])
                    ->where('is_active', true)
                    ->first();
                
                if ($city) {
                    $property->city_id = $city->id;
                    $property->save();
                    $updated++;
                } else {
                    // Log properties that couldn't be matched
                    $notFound[] = [
                        'property_id' => $property->id,
                        'property_name' => $property->name,
                        'city' => $property->city
                    ];
                }
            }
        }
        
        // Log results
        if (!empty($notFound)) {
            \Log::warning('Properties with unmatched cities:', [
                'count' => count($notFound),
                'properties' => $notFound
            ]);
        }
        
        \Log::info("Migration completed: Updated {$updated} properties with city_id");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Optionally clear city_id (but keep the column)
        DB::table('properties')->update(['city_id' => null]);
    }
};
