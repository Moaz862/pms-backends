<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Contact;
use App\Models\ContactType;
use App\Services\VendorAccountService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CreateVendorAccountsForExistingContacts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'vendor:create-accounts-for-contacts';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create vendor payable accounts for existing contacts with vendor-related types';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting vendor account creation for existing contacts...');

        $vendorAccountService = app(VendorAccountService::class);

        // Get all vendor-related contact types
        $vendorTypes = ContactType::vendorTypes()->active()->get();
        
        if ($vendorTypes->isEmpty()) {
            $this->warn('No vendor contact types found. Please run ContactTypesSeeder first.');
            return 1;
        }

        $vendorTypeIds = $vendorTypes->pluck('id')->toArray();
        $this->info("Found " . count($vendorTypeIds) . " vendor contact types");

        // Get all contacts with vendor types
        $contacts = Contact::whereIn('contact_type_id', $vendorTypeIds)
            ->orWhere(function($query) use ($vendorTypes) {
                // Also check old type column for backward compatibility
                foreach ($vendorTypes as $type) {
                    $query->orWhere('type', $type->code);
                }
            })
            ->get();

        $this->info("Found " . $contacts->count() . " contacts with vendor types");

        $created = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($contacts as $contact) {
            try {
                // Ensure contact has contact_type_id set
                if (!$contact->contact_type_id) {
                    $contactType = ContactType::where('code', $contact->type)->first();
                    if ($contactType) {
                        $contact->contact_type_id = $contactType->id;
                        $contact->save();
                    }
                }

                $account = $vendorAccountService->getOrCreateVendorPayableAccount($contact);
                
                if ($account) {
                    $created++;
                    $this->line("Created account for: {$contact->name} (Account: {$account->account_code} - {$account->account_name})");
                } else {
                    $skipped++;
                    $this->warn("Skipped: {$contact->name} (no vendor type or account creation failed)");
                }
            } catch (\Exception $e) {
                $errors++;
                $this->error("Error processing {$contact->name}: " . $e->getMessage());
                Log::error('Failed to create vendor account for contact', [
                    'contact_id' => $contact->id,
                    'contact_name' => $contact->name,
                    'error' => $e->getMessage()
                ]);
            }
        }

        // Update existing payables to link to vendor accounts
        $this->info('Linking existing payables to vendor accounts...');
        $payablesUpdated = 0;

        foreach ($contacts as $contact) {
            $account = $vendorAccountService->getOrCreateVendorPayableAccount($contact);
            if ($account) {
                $updated = $vendorAccountService->updatePayablesWithVendorAccount($contact, $account);
                if ($updated > 0) {
                    $payablesUpdated += $updated;
                    $this->line("Linked {$updated} payable(s) for: {$contact->name}");
                }
            }
        }

        $this->info("\nSummary:");
        $this->info("  Accounts created: {$created}");
        $this->info("  Contacts skipped: {$skipped}");
        $this->info("  Errors: {$errors}");
        $this->info("  Payables linked: {$payablesUpdated}");

        $this->info('Vendor account creation completed!');

        return 0;
    }
}

