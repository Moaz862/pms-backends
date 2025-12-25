<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Contact;
use App\Models\City;

class FixNullCityContacts extends Command
{
    protected $signature = 'contacts:fix-null-cities 
                            {--default-city= : City name to assign to contacts with NULL city (e.g., Dubai)}
                            {--delete : Delete contacts with NULL cities instead of fixing them}
                            {--dry-run : Show what would be done without making changes}';
    
    protected $description = 'Fix or remove contacts with NULL city_id values';

    public function handle()
    {
        $dryRun = $this->option('dry-run');
        $shouldDelete = $this->option('delete');
        $defaultCityName = $this->option('default-city');
        
        if ($dryRun) {
            $this->info('🔍 DRY RUN MODE - No changes will be made');
            $this->newLine();
        }

        // Find contacts with NULL city_id
        $nullCityContacts = Contact::whereNull('city_id')
            ->orWhere('city_id', 0)
            ->orWhere(function($q) {
                $q->whereNull('city')->orWhere('city', '');
            })
            ->get();

        if ($nullCityContacts->isEmpty()) {
            $this->info('✅ No contacts with NULL city_id found!');
            return 0;
        }

        $this->warn('Found ' . $nullCityContacts->count() . ' contacts with NULL or invalid city_id:');
        $this->newLine();

        if ($shouldDelete) {
            // Delete mode
            foreach ($nullCityContacts as $contact) {
                $this->line(sprintf(
                    '🗑️  [ID: %s] %s (%s) - Will be DELETED',
                    substr($contact->id, 0, 8) . '...',
                    $contact->name,
                    $contact->email
                ));
            }

            if (!$dryRun) {
                $count = $nullCityContacts->count();
                Contact::whereIn('id', $nullCityContacts->pluck('id'))->delete();
                $this->newLine();
                $this->info("✅ Deleted $count contacts with NULL cities");
            } else {
                $this->newLine();
                $this->comment('💡 Run without --dry-run to actually delete: php artisan contacts:fix-null-cities --delete');
            }
        } else {
            // Fix mode - assign to default city
            if (!$defaultCityName) {
                $this->error('❌ Please specify a default city using --default-city option');
                $this->comment('Example: php artisan contacts:fix-null-cities --default-city=Dubai');
                return 1;
            }

            // Find the default city
            $defaultCity = City::whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($defaultCityName))])
                ->first();

            if (!$defaultCity) {
                $this->error("❌ City '$defaultCityName' not found in database");
                $this->comment('Available cities:');
                City::orderBy('name')->get()->each(function($city) {
                    $this->line("   - {$city->name} (ID: {$city->id})");
                });
                return 1;
            }

            $this->info("📍 Will assign contacts to: {$defaultCity->name} (ID: {$defaultCity->id})");
            $this->newLine();

            $fixed = 0;
            foreach ($nullCityContacts as $contact) {
                $this->line(sprintf(
                    '🔧 [ID: %s] %s (%s) → %s',
                    substr($contact->id, 0, 8) . '...',
                    $contact->name,
                    $contact->email,
                    $defaultCity->name
                ));

                if (!$dryRun) {
                    $contact->city_id = $defaultCity->id;
                    $contact->city = $defaultCity->name;
                    $contact->save();
                }
                
                $fixed++;
            }

            $this->newLine();
            
            if ($dryRun) {
                $this->info('🔍 DRY RUN SUMMARY:');
                $this->info("   Would fix: $fixed contacts → assign to {$defaultCity->name}");
                $this->newLine();
                $this->comment("💡 Run without --dry-run to apply: php artisan contacts:fix-null-cities --default-city={$defaultCityName}");
            } else {
                $this->info('✅ COMPLETED:');
                $this->info("   Fixed: $fixed contacts → assigned to {$defaultCity->name}");
            }
        }

        return 0;
    }
}

