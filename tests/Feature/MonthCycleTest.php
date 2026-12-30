<?php

namespace Tests\Feature;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\SendSpeakers;
use App\Models\Speaker;
use App\Models\Speech;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MonthCycleTest extends TestCase
{
    use RefreshDatabase;

    private const CONGREGATION = 'Congregação Norte';

    public function test_dashboard_shows_where_next_months_cycle_stands_ignoring_weekends_nobody_goes(): void
    {
        $this->travelTo('2027-01-10 09:00:00');
        $user = User::factory()->forCongregation(self::CONGREGATION)->create();
        $this->actingAs($user);
        $speech = Speech::factory()->create();
        $complete = Speaker::factory()->forCongregation(self::CONGREGATION)->create(['phone' => '11999990000']);
        $complete->speeches()->attach($speech);
        $noPhone = Speaker::factory()->forCongregation(self::CONGREGATION)->create(['name' => 'Sem Telefone', 'phone' => null]);
        $noPhone->speeches()->attach($speech);
        Speaker::factory()->forCongregation(self::CONGREGATION)->create(['phone' => null, 'paused_until' => '2027-06-01']);
        Speaker::factory()->forCongregation('Congregação Sul')->create(['phone' => null]);

        $next = Schedule::factory()->forCongregation(self::CONGREGATION)->create(['month' => '2027-02-01', 'offer_sent_at' => now()]);
        $confirmed = SendSpeakers::factory()->for($next)->create(['date' => '2027-02-07', 'speaker_id' => $complete->id, 'speech_id' => $speech->id]);
        $confirmed->forceFill(['status' => SendSpeakers::STATUS_CONFIRMED])->save();
        $waiting = SendSpeakers::factory()->for($next)->create(['date' => '2027-02-14', 'speaker_id' => $noPhone->id, 'speech_id' => $speech->id]);
        $waiting->forceFill(['status' => SendSpeakers::STATUS_INVITED, 'invited_at' => now()->subDays(4)])->save();
        $recent = SendSpeakers::factory()->for($next)->create(['date' => '2027-02-21', 'speaker_id' => $complete->id]);
        $recent->forceFill(['status' => SendSpeakers::STATUS_INVITED, 'invited_at' => now()->subDay()])->save();
        SendSpeakers::factory()->for($next)->create(['date' => '2027-02-28']);
        ReceiveSpeakers::factory()->for($next)->create(['date' => '2027-02-06', 'speaker' => 'Visitante', 'speech_id' => $speech->id]);
        ReceiveSpeakers::factory()->for($next)->create(['date' => '2027-02-13', 'speaker' => 'Outro', 'speech_id' => $speech->id]);
        ReceiveSpeakers::factory()->for($next)->create(['date' => '2027-02-20']);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('cycle.month', '02/2027')
                ->where('cycle.steps.1.done', true)
                ->where('cycle.steps.2.detail', '2 de 3')
                ->where('cycle.steps.3.detail', '3 de 3')
                ->where('cycle.steps.3.done', true)
                ->where('cycle.steps.4.detail', '1 de 3')
                ->where('cycle.steps.4.done', false)
                ->where('cycle.steps.5.detail', '2 de 3')
                ->has('cycle.waiting', 1)
                ->where('cycle.waiting.0.id', $waiting->id)
                ->has('cycle.incomplete_speakers', 1)
                ->where('cycle.incomplete_speakers.0.name', 'Sem Telefone')
                ->where('cycle.incomplete_speakers.0.missing', ['telefone']));
    }
}
