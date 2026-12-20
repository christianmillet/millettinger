<?php

namespace Database\Factories;

use App\Enums\Audience;
use App\Enums\MomentKind;
use App\Models\Moment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Moment>
 */
class MomentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'kind' => MomentKind::Everyday,
            'happened_on' => now()->subDays(fake()->numberBetween(0, 300))->toDateString(),
            'date_precision' => 'day',
            'audience' => Audience::People,
        ];
    }
}
