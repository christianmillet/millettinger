<?php

namespace Database\Factories;

use App\Models\Tribe;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tribe>
 */
class TribeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['name' => ucfirst(fake()->words(2, true))];
    }
}
