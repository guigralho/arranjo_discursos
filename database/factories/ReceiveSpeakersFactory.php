<?php

namespace Database\Factories;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReceiveSpeakers>
 */
class ReceiveSpeakersFactory extends Factory
{
    /**
     * Define the model's default state. The row inherits the tenant of its arrangement.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'schedule_id' => Schedule::factory(),
            'congregation_id' => fn (array $attributes) => Schedule::withoutGlobalScopes()
                ->find($attributes['schedule_id'])
                ?->congregation_id,
            'date' => now()->startOfMonth()->addMonth()->format('Y-m-d'),
            'speaker' => null,
            'speech_id' => null,
            'is_guest' => false,
        ];
    }
}
