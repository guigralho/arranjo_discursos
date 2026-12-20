<?php

namespace Tests\Feature\Auth;

use App\Models\Schedule;
use App\Models\Speaker;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'congregation_id' => 'Congregação Nova',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('users', ['email' => 'test@example.com', 'congregation_id' => 'Congregação Nova']);
    }

    public function test_registration_requires_a_congregation(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('congregation_id');

        $this->assertGuest();
    }

    /**
     * @return array<string, array{0: Closure(): mixed, 1: string}>
     */
    public static function existingCongregations(): array
    {
        return [
            'congregation of a user' => [fn () => User::factory()->forCongregation('Congregação Norte')->create(), 'Congregação Norte'],
            'same name in another letter case' => [fn () => User::factory()->forCongregation('Congregação Norte')->create(), 'congregação norte'],
            'congregation of a speaker' => [fn () => Speaker::factory()->forCongregation('Congregação Norte')->create(), 'Congregação Norte'],
            'congregation of an arrangement' => [fn () => Schedule::factory()->forCongregation('Congregação Norte')->create(), 'Congregação Norte'],
        ];
    }

    #[DataProvider('existingCongregations')]
    public function test_registration_into_an_existing_congregation_requires_an_invitation(Closure $createExistingRecord, string $typedCongregation): void
    {
        $createExistingRecord();

        $this->post('/register', [
            'name' => 'Intruder',
            'email' => 'intruder@example.com',
            'congregation_id' => $typedCongregation,
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('congregation_id');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'intruder@example.com']);
    }
}
