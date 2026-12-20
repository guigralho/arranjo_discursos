<?php

namespace Database\Factories;

use App\Models\Speaker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Speaker>
 */
class SpeakerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'congregation_id' => 'Congregação '.fake()->unique()->lastName(),
            'name' => fake()->name(),
            'privilege' => fake()->randomElement(['Ancião', 'Servo ministerial']),
            'phone' => fake()->numerify('(11) 9####-####'),
        ];
    }

    /**
     * Place the speaker in the given congregation (tenant).
     */
    public function forCongregation(?string $congregationId): static
    {
        return $this->state(fn (array $attributes) => [
            'congregation_id' => $congregationId,
        ]);
    }
}
