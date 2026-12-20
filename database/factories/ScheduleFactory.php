<?php

namespace Database\Factories;

use App\Models\Schedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Schedule>
 */
class ScheduleFactory extends Factory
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
            'congregation' => fake()->city(),
            'month' => now()->startOfMonth()->addMonth()->format('Y-m-d'),
            'day' => 'Domingo',
            'hour' => '09h30',
            'address' => fake()->streetAddress(),
            'contact' => fake()->name(),
            'phone' => fake()->numerify('(11) 9####-####'),
        ];
    }

    /**
     * Place the arrangement in the given congregation (tenant).
     */
    public function forCongregation(?string $congregationId): static
    {
        return $this->state(fn (array $attributes) => [
            'congregation_id' => $congregationId,
        ]);
    }
}
