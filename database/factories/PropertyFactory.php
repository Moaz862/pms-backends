<?php

namespace Database\Factories;

use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

class PropertyFactory extends Factory
{
    protected $model = Property::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->company . ' Building',
            'city' => $this->faker->randomElement(['Dubai', 'Abu Dhabi', 'Sharjah', 'Ajman']),
            'country' => 'UAE',
            'address' => $this->faker->address,
            'property_type' => $this->faker->randomElement(['Residential', 'Commercial', 'Industrial']),
            'total_units' => $this->faker->numberBetween(10, 100),
            'year_built' => $this->faker->year,
        ];
    }
}
