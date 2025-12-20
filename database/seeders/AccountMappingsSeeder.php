<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Services\AccountMappingService;

class AccountMappingsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $service = new AccountMappingService();
        $service->seedDefaultMappings();
        
        $this->command->info('Account mappings seeded successfully.');
    }
}
