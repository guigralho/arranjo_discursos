<?php

namespace Tests\Feature;

use App\Models\Speech;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpeechDoNotUseTest extends TestCase
{
    use RefreshDatabase;

    public function test_usable_scope_hides_flagged_speeches_until_deadline_passes(): void
    {
        $make = fn (array $a) => Speech::forceCreate(['number' => fake()->unique()->numberBetween(1, 999), 'theme' => fake()->unique()->sentence()] + $a);
        $free = $make([]);
        $forever = $make(['do_not_use' => true]);
        $future = $make(['do_not_use' => true, 'do_not_use_until' => now()->addDay()->toDateString()]);
        $expired = $make(['do_not_use' => true, 'do_not_use_until' => now()->subDay()->toDateString()]);

        $this->assertEqualsCanonicalizing(
            [$free->id, $expired->id],
            Speech::usable()->pluck('id')->all()
        );
    }
}
