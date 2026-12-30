<?php

namespace Tests\Feature;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\SendSpeakers;
use App\Models\Speaker;
use App\Models\Speech;
use App\Models\User;
use App\Services\SpeakerRotationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InvitationStatusTest extends TestCase
{
    use RefreshDatabase;

    private const CONGREGATION = 'Congregação Norte';

    private User $user;

    private Schedule $schedule;

    private Speaker $speaker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-10 09:00:00');
        $this->user = User::factory()->forCongregation(self::CONGREGATION)->create();
        $this->schedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create(['month' => '2027-02-01']);
        $this->speaker = Speaker::factory()->forCongregation(self::CONGREGATION)->create(['name' => 'João Silva']);
    }

    private function sendRow(array $attributes = []): SendSpeakers
    {
        return SendSpeakers::factory()->for($this->schedule)->create([
            'date' => '2027-02-07',
            'speaker_id' => $this->speaker->id,
            ...$attributes,
        ]);
    }

    public function test_a_row_with_a_speaker_gets_a_response_link(): void
    {
        $this->assertNotNull($this->sendRow()->response_token);
        $this->assertNull($this->sendRow(['speaker_id' => null])->response_token);
    }

    public function test_changing_speaker_theme_or_date_starts_a_new_invitation(): void
    {
        $row = $this->sendRow();
        $row->forceFill(['status' => SendSpeakers::STATUS_CONFIRMED, 'responded_at' => now()])->save();
        $oldToken = $row->response_token;
        $otherSpeaker = Speaker::factory()->forCongregation(self::CONGREGATION)->create();

        $this->actingAs($this->user)->post(route('schedules.save-send', $this->schedule), [
            'weeks' => [['id' => $row->id, 'date' => '07/02/2027', 'speaker' => $otherSpeaker->id]],
        ])->assertSessionHasNoErrors();

        $row->refresh();
        $this->assertSame(SendSpeakers::STATUS_PENDING, $row->status);
        $this->assertNull($row->responded_at);
        $this->assertNotSame($oldToken, $row->response_token);
    }

    public function test_saving_the_same_row_again_keeps_the_answer(): void
    {
        $row = $this->sendRow();
        $row->forceFill(['status' => SendSpeakers::STATUS_CONFIRMED])->save();

        $this->actingAs($this->user)->post(route('schedules.save-send', $this->schedule), [
            'weeks' => [['id' => $row->id, 'date' => '07/02/2027', 'speaker' => $this->speaker->id]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(SendSpeakers::STATUS_CONFIRMED, $row->refresh()->status);
    }

    public function test_sending_the_whatsapp_marks_the_speaker_invited_without_undoing_an_answer(): void
    {
        $pending = $this->sendRow();
        $confirmed = $this->sendRow(['date' => '2027-02-14']);
        $confirmed->forceFill(['status' => SendSpeakers::STATUS_CONFIRMED])->save();

        $this->actingAs($this->user)->post(route('send-speakers.invite', $pending))->assertRedirect();
        $this->actingAs($this->user)->post(route('send-speakers.invite', $confirmed))->assertRedirect();

        $this->assertSame(SendSpeakers::STATUS_INVITED, $pending->refresh()->status);
        $this->assertNotNull($pending->invited_at);
        $this->assertSame(SendSpeakers::STATUS_CONFIRMED, $confirmed->refresh()->status);
    }

    public function test_coordinator_records_the_answer_by_hand(): void
    {
        $row = $this->sendRow();

        $this->actingAs($this->user)
            ->post(route('send-speakers.status', $row), ['status' => SendSpeakers::STATUS_DECLINED])
            ->assertRedirect();

        $row->refresh();
        $this->assertSame(SendSpeakers::STATUS_DECLINED, $row->status);
        $this->assertNotNull($row->responded_at);

        $this->actingAs($this->user)
            ->post(route('send-speakers.status', $row), ['status' => 'talvez'])
            ->assertSessionHasErrors('status');
    }

    public function test_another_congregation_cannot_change_the_invitation(): void
    {
        $row = $this->sendRow();
        $stranger = User::factory()->forCongregation('Congregação Sul')->create();

        $this->actingAs($stranger)->post(route('send-speakers.invite', $row))->assertNotFound();
        $this->actingAs($stranger)->post(route('send-speakers.status', $row), ['status' => 'confirmed'])->assertNotFound();

        $this->assertSame(SendSpeakers::STATUS_PENDING, $row->refresh()->status);
    }

    public function test_speaker_sees_the_designation_without_logging_in_and_opening_changes_nothing(): void
    {
        $speech = Speech::factory()->create(['number' => 12, 'theme' => 'Tema doze']);
        $row = $this->sendRow(['speech_id' => $speech->id]);

        $this->get(route('designations.show', $row->response_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Designation/Show')
                ->where('designation.speaker', 'João Silva')
                ->where('designation.date', '07/02/2027')
                ->where('designation.speech.number', 12)
                ->where('designation.can_answer', true)
                ->missing('designation.phone'));

        $this->assertSame(SendSpeakers::STATUS_PENDING, $row->refresh()->status);
    }

    public function test_speaker_answers_through_the_link(): void
    {
        $row = $this->sendRow();

        $this->post(route('designations.update', $row->response_token), ['answer' => 'confirmed'])
            ->assertRedirect(route('designations.show', $row->response_token));

        $this->assertSame(SendSpeakers::STATUS_CONFIRMED, $row->refresh()->status);
    }

    public function test_link_stops_working_after_the_speaker_changes_the_arrangement_is_deleted_or_the_date_passes(): void
    {
        $row = $this->sendRow();
        $oldToken = $row->response_token;
        $row->update(['speaker_id' => Speaker::factory()->forCongregation(self::CONGREGATION)->create()->id]);
        $this->get(route('designations.show', $oldToken))->assertNotFound();

        $past = $this->sendRow(['date' => '2027-01-09']);
        $this->post(route('designations.update', $past->response_token), ['answer' => 'confirmed'])->assertStatus(410);

        $current = $this->sendRow();
        $this->actingAs($this->user);
        $this->schedule->delete();
        auth()->logout();
        $this->get(route('designations.show', $current->response_token))->assertNotFound();
    }

    public function test_declined_invitations_and_cancelled_visits_do_not_count_as_talks(): void
    {
        $this->sendRow(['date' => '2026-12-06'])->forceFill(['status' => SendSpeakers::STATUS_DECLINED])->save();
        $elsewhere = Schedule::factory()->forCongregation(self::CONGREGATION)->create(['month' => '2027-03-01']);
        SendSpeakers::factory()->for($elsewhere)->create(['date' => '2027-03-07', 'speaker_id' => $this->speaker->id])
            ->forceFill(['status' => SendSpeakers::STATUS_DECLINED])->save();
        ReceiveSpeakers::factory()->for($elsewhere)->create([
            'date' => '2026-11-14', 'speaker_id' => $this->speaker->id, 'speaker' => 'João Silva', 'is_cancelled' => true,
        ]);
        $this->actingAs($this->user);

        $queue = app(SpeakerRotationService::class)->queueFor($this->schedule);

        $this->assertTrue($queue->contains('id', $this->speaker->id));
        $this->assertNull($queue->firstWhere('id', $this->speaker->id)->last_speech_at);
    }

    public function test_cancelled_visit_frees_the_theme(): void
    {
        $speech = Speech::factory()->create();
        ReceiveSpeakers::factory()->for(Schedule::factory()->forCongregation(self::CONGREGATION))
            ->create(['date' => '2026-06-06', 'speech_id' => $speech->id, 'is_cancelled' => true]);

        $this->actingAs($this->user)->post(route('schedules.save-receive', $this->schedule), [
            'weeks' => [['date' => '06/02/2027', 'speech' => $speech->id, 'speaker' => 'Visitante']],
        ])->assertSessionHasNoErrors();
    }

    public function test_substitutes_skip_speakers_already_placed_and_prefer_who_prepared_the_theme(): void
    {
        $speech = Speech::factory()->create();
        $declined = $this->sendRow(['speech_id' => $speech->id]);
        $declined->forceFill(['status' => SendSpeakers::STATUS_DECLINED])->save();
        $placed = Speaker::factory()->forCongregation(self::CONGREGATION)->create(['name' => 'Já escalado']);
        $this->sendRow(['date' => '2027-02-14', 'speaker_id' => $placed->id]);
        Speaker::factory()->forCongregation(self::CONGREGATION)->create(['name' => 'Ana']);
        $prepared = Speaker::factory()->forCongregation(self::CONGREGATION)->create(['name' => 'Zé']);
        $prepared->speeches()->attach($speech);

        $this->actingAs($this->user)
            ->getJson(route('send-speakers.substitutes', $declined))
            ->assertOk()
            ->assertJsonCount(2, 'candidates')
            ->assertJsonPath('candidates.0.name', 'Zé')
            ->assertJsonPath('candidates.0.has_speech', true)
            ->assertJsonPath('candidates.1.name', 'Ana');

        $this->actingAs(User::factory()->forCongregation('Congregação Sul')->create())
            ->getJson(route('send-speakers.substitutes', $declined))
            ->assertNotFound();
    }
}
