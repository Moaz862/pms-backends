<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\Contact;
use App\Models\City;

class FixContactCityIds extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'contacts:fix-city-ids {--dry-run : Show what would be fixed without making changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fix contacts with mismatched city_id by matching city text to actual city_id';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $dryRun = $this->option('dry-run');
        
        if ($dryRun) {
            $this->info('🔍 DRY RUN MODE - No changes will be made');
            $this->newLine();
        }

        // Find all contacts with city text but mismatched city_id
        $brokenContacts = Contact::whereNotNull('city')
            ->where('city', '!=', '')
            ->get()
            ->filter(function ($contact) {
                if (!$contact->city_id) {
                    return true; // No city_id at all
                }
                
                $assignedCity = City::find($contact->city_id);
                if (!$assignedCity) {
                    return true; // Invalid city_id
                }
                
                // Check if city text matches the assigned city name
                return strtolower(trim($assignedCity->name)) !== strtolower(trim($contact->city));
            });

        if ($brokenContacts->isEmpty()) {
            $this->info('✅ No broken contacts found! All city_ids are correct.');
            return 0;
        }

        $this->warn('Found ' . $brokenContacts->count() . ' contacts with mismatched city_id:');
        $this->newLine();

        $fixed = 0;
        $notFound = 0;

        foreach ($brokenContacts as $contact) {
            $currentCity = City::find($contact->city_id);
            
            // Try to find the correct city by matching the text
            $correctCity = City::whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($contact->city))])
                ->first();

            if ($correctCity) {
                $this->line(sprintf(
                    '🔧 [ID: %d] %s: "%s" → city_id: %d (%s) → %d (%s)',
                    $contact->id,
                    $contact->name,
                    $contact->city,
                    $contact->city_id ?? 'NULL',
                    $currentCity ? $currentCity->name : 'NULL',
                    $correctCity->id,
                    $correctCity->name
                ));

                if (!$dryRun) {
                    $contact->city_id = $correctCity->id;
                    $contact->save();
                }
                
                $fixed++;
            } else {
                $this->error(sprintf(
                    '❌ [ID: %d] %s: Cannot find city for "%s"',
                    $contact->id,
                    $contact->name,
                    $contact->city
                ));
                $notFound++;
            }
        }

        $this->newLine();
        
        if ($dryRun) {
            $this->info('🔍 DRY RUN SUMMARY:');
            $this->info("   Would fix: $fixed contacts");
            if ($notFound > 0) {
                $this->warn("   Cannot fix: $notFound contacts (city not found in database)");
            }
            $this->newLine();
            $this->comment('💡 Run without --dry-run to apply changes: php artisan contacts:fix-city-ids');
        } else {
            $this->info('✅ COMPLETED:');
            $this->info("   Fixed: $fixed contacts");
            if ($notFound > 0) {
                $this->warn("   Could not fix: $notFound contacts (city not found in database)");
            }
        }

        return 0;
    }
}

