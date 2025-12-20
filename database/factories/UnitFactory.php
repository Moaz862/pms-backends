<?php

namespace Database\Factories;

use App\Models\Unit;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

class UnitFactory extends Factory
{
    protected $model = Unit::class;

    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'unit_number' => $this->faker->bothify('?-###'),
            'floor' => $this->faker->numberBetween(1, 20),
            'bedrooms' => $this->faker->numberBetween(1, 5),
            'bathrooms' => $this->faker->numberBetween(1, 4),
            'size' => $this->faker->numberBetween(500, 3000),
            'rent_amount' => $this->faker->numberBetween(30000, 200000),
            'status' => $this->faker->randomElement(['vacant', 'occupied', 'maintenance']),
        ];
    }
}
