<?php

namespace Database\Factories;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

class ContactFactory extends Factory
{
    protected $model = Contact::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->name,
            'email' => $this->faker->unique()->safeEmail,
            'phone' => $this->faker->phoneNumber,
            'type' => $this->faker->randomElement(['tenant', 'owner', 'agent']),
            'company' => $this->faker->optional()->company,
            'address' => $this->faker->address,
        ];
    }
}
