<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CitySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = Carbon::now();
        
        $cities = [
            ['name' => 'Dubai', 'country' => 'UAE', 'code' => 'DXB', 'is_active' => true],
            ['name' => 'Abu Dhabi', 'country' => 'UAE', 'code' => 'AUH', 'is_active' => true],
            ['name' => 'Sharjah', 'country' => 'UAE', 'code' => 'SHJ', 'is_active' => true],
            ['name' => 'Ajman', 'country' => 'UAE', 'code' => 'AJM', 'is_active' => true],
            ['name' => 'Ras Al Khaimah', 'country' => 'UAE', 'code' => 'RAK', 'is_active' => true],
            ['name' => 'Fujairah', 'country' => 'UAE', 'code' => 'FUJ', 'is_active' => true],
            ['name' => 'Umm Al Quwain', 'country' => 'UAE', 'code' => 'UAQ', 'is_active' => true],
        ];

        foreach ($cities as $city) {
            DB::table('cities')->insert(array_merge($city, [
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }

        // Assign Super Admin to all cities
        $superAdmin = DB::table('users')->where('email', 'admin@pms.com')->first();
        if ($superAdmin) {
            $cityIds = DB::table('cities')->pluck('id');
            foreach ($cityIds as $cityId) {
                DB::table('user_cities')->insert([
                    'user_id' => $superAdmin->id,
                    'city_id' => $cityId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        echo "✅ Cities seeded successfully!\n";
        echo "✅ Super Admin assigned to all cities!\n";
    }
}
