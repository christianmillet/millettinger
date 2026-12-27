<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'role' => Role::Member,
            'remember_token' => Str::random(10),
        ];
    }

    /** A login on a new person record, named the same. */
    public function forPerson(?Person $person = null): static
    {
        return $this->state(fn (array $attributes) => [
            'person_id' => ($person ?? Person::factory()->create())->id,
        ])->afterCreating(function (User $user) {
            $user->update(['name' => $user->person->displayName()]);
        });
    }

    /** Someone who has finished joining. The password is "maple-street". */
    public function withPassword(): static
    {
        return $this->state(fn () => ['password' => 'maple-street']);
    }

    public function host(): static
    {
        return $this->state(fn () => ['role' => Role::Host]);
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => Role::Admin]);
    }
}
