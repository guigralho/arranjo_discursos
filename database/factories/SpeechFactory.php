<?php

namespace Database\Factories;

use App\Models\Speech;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Speech>
 */
class SpeechFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->numberBetween(1, 999),
            'theme' => rtrim(fake()->sentence(5), '.'),
        ];
    }
}
