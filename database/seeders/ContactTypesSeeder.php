<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\ContactType;

class ContactTypesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $contactTypes = [
            ['code' => 'owner', 'name' => 'Owner', 'description' => 'Property owner', 'is_vendor_type' => false, 'display_order' => 1],
            ['code' => 'tenant', 'name' => 'Tenant', 'description' => 'Property tenant', 'is_vendor_type' => false, 'display_order' => 2],
            ['code' => 'service_provider', 'name' => 'Real Estate', 'description' => 'Real estate service provider', 'is_vendor_type' => false, 'display_order' => 3],
            ['code' => 'contractor', 'name' => 'Contractor', 'description' => 'Contractor for construction/maintenance work', 'is_vendor_type' => true, 'display_order' => 4],
            ['code' => 'vendor', 'name' => 'Vendor', 'description' => 'Vendor for supplies and services', 'is_vendor_type' => true, 'display_order' => 5],
            ['code' => 'employee', 'name' => 'Employee', 'description' => 'Company employee', 'is_vendor_type' => true, 'display_order' => 6],
            ['code' => 'hr', 'name' => 'HR', 'description' => 'Human resources contact', 'is_vendor_type' => false, 'display_order' => 7],
            ['code' => 'technician', 'name' => 'Technician', 'description' => 'Technical service provider', 'is_vendor_type' => false, 'display_order' => 8],
            ['code' => 'gov_legal', 'name' => 'Gov/Legal', 'description' => 'Government or legal entity', 'is_vendor_type' => true, 'display_order' => 9],
            ['code' => 'consultant', 'name' => 'Consultant', 'description' => 'Consulting services provider', 'is_vendor_type' => true, 'display_order' => 10],
            ['code' => 'services', 'name' => 'Services', 'description' => 'General services provider', 'is_vendor_type' => true, 'display_order' => 11],
        ];

        foreach ($contactTypes as $type) {
            ContactType::updateOrCreate(
                ['code' => $type['code']],
                $type
            );
        }
    }
}

