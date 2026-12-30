<?php

namespace Database\Factories;

use App\Models\CreatorApplication;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreatorApplication>
 */
class CreatorApplicationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'works' => fake()->paragraph(),
            'links' => 'https://example.com/work',
            'rights_held' => fake()->sentence(),
            'status' => 'pending',
        ];
    }
}
