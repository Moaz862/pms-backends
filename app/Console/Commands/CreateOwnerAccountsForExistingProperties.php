<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Property;
use App\Models\Contract;
use App\Services\OwnerAccountService;

class CreateOwnerAccountsForExistingProperties extends Command
{
    protected $signature = 'landlord:create-owner-accounts';
    protected $description = 'Create owner payable accounts for existing properties with owners';

    public function handle()
    {
        $this->info('Starting to create owner payable accounts for existing properties...');
        
        $ownerAccountService = app(OwnerAccountService::class);
        
        // Get all properties that have an owner
        $properties = Property::whereNotNull('owner_id')
            ->with('owner')
            ->get();
        
        $this->info("Found {$properties->count()} properties with owners");
        
        $created = 0;
        $existing = 0;
        $failed = 0;
        
        $bar = $this->output->createProgressBar($properties->count());
        $bar->start();
        
        foreach ($properties as $property) {
            try {
                // Try to create owner account (will skip if already exists)
                $ownerAccount = $ownerAccountService->getOrCreateOwnerPayableAccount($property);
                
                if ($ownerAccount) {
                    // Check if it was just created or already existed
                    $wasJustCreated = $ownerAccount->wasRecentlyCreated ?? false;
                    
                    if ($wasJustCreated || !$ownerAccount->created_at || $ownerAccount->created_at->isToday()) {
                        $created++;
                        $this->newLine();
                        $this->info("✓ Created: {$ownerAccount->account_code} - {$ownerAccount->account_name}");
                    } else {
                        $existing++;
                    }
                    
                    // Update contracts for this property
                    $contractsUpdated = $ownerAccountService->updateContractsWithOwnerAccount($property, $ownerAccount);
                    
                    if ($contractsUpdated > 0) {
                        $this->info("  → Updated {$contractsUpdated} contract(s) for property: {$property->name}");
                    }
                } else {
                    $this->newLine();
                    $this->warn("⚠ Skipped: {$property->name} (no owner found)");
                }
            } catch (\Exception $e) {
                $failed++;
                $this->newLine();
                $this->error("✗ Failed: {$property->name} - {$e->getMessage()}");
            }
            
            $bar->advance();
        }
        
        $bar->finish();
        $this->newLine(2);
        
        // Summary
        $this->info('═══════════════════════════════════════');
        $this->info('Summary:');
        $this->info("Total properties: {$properties->count()}");
        $this->info("✓ Accounts created: {$created}");
        $this->info("• Already existing: {$existing}");
        $this->info("✗ Failed: {$failed}");
        $this->info('═══════════════════════════════════════');
        
        if ($created > 0) {
            $this->newLine();
            $this->info('✅ Done! Owner accounts have been created.');
            $this->info('💡 You can now view them in:');
            $this->info('   - /finance/chart-of-accounts (under Owner Payables)');
            $this->info('   - /finance/owner-settlements');
        }
        
        if ($created == 0 && $existing > 0) {
            $this->newLine();
            $this->info('ℹ️  All owner accounts already exist.');
            $this->info('   Contracts have been linked where needed.');
        }
        
        return 0;
    }
}

