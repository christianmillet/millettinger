<?php

namespace Database\Factories;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('+1 week', '+3 months');

        return [
            'title' => ucfirst(fake()->words(3, true)),
            'description' => fake()->paragraph(),
            'starts_at' => $start,
            'ends_at' => (clone $start)->modify('+4 hours'),
            'location' => fake()->city(),
            'status' => EventStatus::Published,
            'host_id' => User::factory()->host(),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => EventStatus::Draft]);
    }

    public function past(): static
    {
        return $this->state(fn () => ['starts_at' => now()->subWeek(), 'ends_at' => now()->subWeek()->addHours(4)]);
    }
}
