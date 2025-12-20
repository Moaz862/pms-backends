<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\Models\City;
use App\Models\Contact;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Populate city_id for existing contacts based on city name
        $contacts = Contact::whereNull('city_id')->get();
        
        $updated = 0;
        $notFound = [];
        
        foreach ($contacts as $contact) {
            if ($contact->city) {
                // Try to find city by name (case-insensitive, trimmed)
                $cityName = trim($contact->city);
                $city = City::whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$cityName])
                    ->where('is_active', true)
                    ->first();
                
                // If exact match not found, try partial match
                if (!$city) {
                    $city = City::whereRaw('LOWER(name) LIKE LOWER(?)', ['%' . $cityName . '%'])
                        ->where('is_active', true)
                        ->first();
                }
                
                // Reverse partial match - city name contains contact city
                if (!$city) {
                    $city = City::whereRaw('LOWER(?) LIKE CONCAT(\'%\', LOWER(name), \'%\')', [$cityName])
                        ->where('is_active', true)
                        ->first();
                }
                
                if ($city) {
                    $contact->city_id = $city->id;
                    // Also update city string to match exactly (normalize)
                    $contact->city = $city->name;
                    $contact->save();
                    $updated++;
                } else {
                    // Log contacts that couldn't be matched
                    $notFound[] = [
                        'contact_id' => $contact->id,
                        'contact_name' => $contact->name,
                        'city' => $contact->city
                    ];
                }
            }
        }
        
        // Log results
        if (!empty($notFound)) {
            \Log::warning('Contacts with unmatched cities:', [
                'count' => count($notFound),
                'contacts' => $notFound
            ]);
        }
        
        \Log::info("Migration completed: Updated {$updated} contacts with city_id");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Optionally clear city_id (but keep the column)
        DB::table('contacts')->update(['city_id' => null]);
    }
};
