<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CongregationInvitationTest extends TestCase
{
    use RefreshDatabase;

    private const CONGREGATION = 'Congregação Norte';

    private User $inviter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inviter = User::factory()->forCongregation(self::CONGREGATION)->create(['name' => 'Marcos Prado']);
    }

    private function invitationUrl(?User $inviter = null): string
    {
        return URL::temporarySignedRoute('register.invitation', now()->addDays(3), ['inviter' => $inviter ?? $this->inviter]);
    }

    /**
     * @return array<string, string>
     */
    private function newAccount(): array
    {
        return [
            'name' => 'Lucas Ramos',
            'email' => 'lucas@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ];
    }

    public function test_profile_link_lets_a_new_member_join_the_inviters_congregation(): void
    {
        $invitationUrl = null;
        $this->actingAs($this->inviter)
            ->get(route('profile.edit'))
            ->assertInertia(function (Assert $page) use (&$invitationUrl) {
                $invitationUrl = $page->toArray()['props']['invitation']['url'];
            });
        Auth::logout();

        $this->post($invitationUrl, $this->newAccount())
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'lucas@example.com', 'congregation_id' => self::CONGREGATION]);
    }

    public function test_invitation_screen_names_the_inviter_and_the_congregation(): void
    {
        $invitationUrl = $this->invitationUrl();

        $this->get($invitationUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('invitation.inviterName', 'Marcos Prado')
                ->where('invitation.congregation', self::CONGREGATION)
                ->where('invitation.acceptUrl', $invitationUrl));
    }

    public function test_invited_member_cannot_choose_another_congregation(): void
    {
        $this->post($this->invitationUrl(), [...$this->newAccount(), 'congregation_id' => 'Congregação Sul']);

        $this->assertDatabaseHas('users', ['email' => 'lucas@example.com', 'congregation_id' => self::CONGREGATION]);
    }

    public function test_invitation_with_a_tampered_inviter_is_rejected(): void
    {
        $otherCongregationMember = User::factory()->forCongregation('Congregação Sul')->create();
        $tamperedUrl = str_replace(
            "/register/invite/{$this->inviter->id}?",
            "/register/invite/{$otherCongregationMember->id}?",
            $this->invitationUrl(),
        );

        $this->post($tamperedUrl, $this->newAccount())->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'lucas@example.com']);
    }

    public function test_expired_invitation_is_rejected(): void
    {
        $invitationUrl = $this->invitationUrl();
        $this->travel(4)->days();

        $this->post($invitationUrl, $this->newAccount())->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'lucas@example.com']);
    }
}
