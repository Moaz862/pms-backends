<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Property;
use App\Models\City;

class FixPropertyCityIds extends Command
{
    protected $signature = 'properties:fix-city-ids {--dry-run : Show what would be fixed without making changes}';
    protected $description = 'Fix properties with mismatched city_id by matching city text to actual city_id';

    public function handle()
    {
        $dryRun = $this->option('dry-run');
        
        if ($dryRun) {
            $this->info('🔍 DRY RUN MODE - No changes will be made');
            $this->newLine();
        }

        // Find properties with city text but mismatched city_id
        $brokenProperties = Property::whereNotNull('city')
            ->where('city', '!=', '')
            ->get()
            ->filter(function ($property) {
                if (!$property->city_id) {
                    return true;
                }
                
                $assignedCity = City::find($property->city_id);
                if (!$assignedCity) {
                    return true;
                }
                
                return strtolower(trim($assignedCity->name)) !== strtolower(trim($property->city));
            });

        if ($brokenProperties->isEmpty()) {
            $this->info('✅ No broken properties found! All city_ids are correct.');
            return 0;
        }

        $this->warn('Found ' . $brokenProperties->count() . ' properties with mismatched city_id:');
        $this->newLine();

        $fixed = 0;
        $notFound = 0;

        foreach ($brokenProperties as $property) {
            $currentCity = City::find($property->city_id);
            
            // Try to find the correct city by matching the text
            $correctCity = City::whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($property->city))])
                ->first();

            if ($correctCity) {
                $this->line(sprintf(
                    '🔧 [ID: %d] %s: "%s" → city_id: %d (%s) → %d (%s)',
                    $property->id,
                    $property->name,
                    $property->city,
                    $property->city_id ?? 'NULL',
                    $currentCity ? $currentCity->name : 'NULL',
                    $correctCity->id,
                    $correctCity->name
                ));

                if (!$dryRun) {
                    $property->city_id = $correctCity->id;
                    $property->save();
                }
                
                $fixed++;
            } else {
                $this->error(sprintf(
                    '❌ [ID: %d] %s: Cannot find city for "%s"',
                    $property->id,
                    $property->name,
                    $property->city
                ));
                $notFound++;
            }
        }

        $this->newLine();
        
        if ($dryRun) {
            $this->info('🔍 DRY RUN SUMMARY:');
            $this->info("   Would fix: $fixed properties");
            if ($notFound > 0) {
                $this->warn("   Cannot fix: $notFound properties (city not found in database)");
            }
            $this->newLine();
            $this->comment('💡 Run without --dry-run to apply changes: php artisan properties:fix-city-ids');
        } else {
            $this->info('✅ COMPLETED:');
            $this->info("   Fixed: $fixed properties");
            if ($notFound > 0) {
                $this->warn("   Could not fix: $notFound properties (city not found in database)");
            }
        }

        return 0;
    }
}

