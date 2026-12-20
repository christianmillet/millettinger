<?php

namespace Database\Factories;

use App\Models\Household;
use App\Models\Pet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pet>
 */
class PetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'household_id' => Household::factory(),
            'name' => fake()->randomElement(['Biscuit', 'Daisy', 'Milo', 'Rosie', 'Scout']),
            'species' => 'dog',
        ];
    }
}
