<?php

namespace Database\Factories;

use App\Models\Household;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Person>
 */
class PersonFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'birth_date' => fake()->dateTimeBetween('-90 years', '-1 year')->format('Y-m-d'),
            'email' => fake()->unique()->safeEmail(),
        ];
    }

    public function in(Household $household): static
    {
        return $this->state(fn () => ['household_id' => $household->id]);
    }
}
