<?php

namespace Tests\Feature;

use App\Exports\SpeakerSpeechesExport;
use App\Models\Schedule;
use App\Models\SendSpeakers;
use App\Models\Speaker;
use App\Models\Speech;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class SpeakerTest extends TestCase
{
    use RefreshDatabase;

    private const CONGREGATION = 'Congregação Norte';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-10 09:00:00');
        $this->user = User::factory()->forCongregation(self::CONGREGATION)->create();
    }

    private function speaker(array $attributes = []): Speaker
    {
        return Speaker::factory()->forCongregation(self::CONGREGATION)->create($attributes);
    }

    private function talk(Speaker $speaker, string $date): void
    {
        SendSpeakers::factory()
            ->for(Schedule::factory()->forCongregation(self::CONGREGATION))
            ->create(['date' => $date, 'speaker_id' => $speaker->id]);
    }

    public function test_list_shows_the_last_past_talk_and_the_next_designation(): void
    {
        $speaker = $this->speaker(['paused_until' => '2027-03-31']);
        $this->talk($speaker, '2026-11-08');
        $this->talk($speaker, '2027-02-07');

        $this->actingAs($this->user)
            ->get(route('speakers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('list.data.0.last_speech_at', '2026-11-08')
                ->where('list.data.0.next_designation_at', '2027-02-07')
                ->where('list.data.0.paused_until', '31/03/2027'));
    }

    public function test_list_orders_by_the_last_talk_with_who_never_spoke_first(): void
    {
        $recent = $this->speaker(['name' => 'Recente']);
        $this->talk($recent, '2026-12-06');
        $old = $this->speaker(['name' => 'Antigo']);
        $this->talk($old, '2026-03-01');
        $this->speaker(['name' => 'Nunca']);

        $this->actingAs($this->user)
            ->get(route('speakers.index', ['orderField' => 'last_speech_at', 'orderDir' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('list.data.0.name', 'Nunca')
                ->where('list.data.1.name', 'Antigo')
                ->where('list.data.2.name', 'Recente'));
    }

    public function test_speaker_can_be_paused_with_a_reason(): void
    {
        $speaker = $this->speaker(['privilege' => 'Ancião']);

        $this->actingAs($this->user)
            ->put(route('speakers.update', $speaker), [
                'name' => $speaker->name,
                'privilege' => 'Ancião',
                'paused_until' => '28/02/2027',
                'pause_reason' => 'Viagem',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('speakers', ['id' => $speaker->id, 'paused_until' => '2027-02-28', 'pause_reason' => 'Viagem']);
    }

    public function test_clearing_the_pause_also_clears_its_reason(): void
    {
        $speaker = $this->speaker(['privilege' => 'Servo', 'paused_until' => '2027-02-28', 'pause_reason' => 'Viagem']);

        $this->actingAs($this->user)
            ->put(route('speakers.update', $speaker), [
                'name' => $speaker->name,
                'privilege' => 'Servo',
                'paused_until' => '',
                'pause_reason' => 'Viagem',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('speakers', ['id' => $speaker->id, 'paused_until' => null, 'pause_reason' => null]);
    }

    public function test_pause_date_must_be_a_day_month_year_date(): void
    {
        $speaker = $this->speaker(['privilege' => 'Servo']);

        $this->actingAs($this->user)
            ->put(route('speakers.update', $speaker), [
                'name' => $speaker->name,
                'privilege' => 'Servo',
                'paused_until' => '2027-02-28',
            ])
            ->assertSessionHasErrors('paused_until');
    }

    public function test_themes_export_keeps_the_selection_order_and_speakers_without_themes(): void
    {
        Excel::fake();
        $withThemes = $this->speaker(['name' => 'Com temas']);
        $withThemes->speeches()->attach(Speech::factory()->create());
        $withoutThemes = $this->speaker(['name' => 'Sem temas']);

        $this->actingAs($this->user)
            ->get(route('speakers.download-speeches', ['ids' => [$withoutThemes->id, $withThemes->id]]))
            ->assertOk();

        Excel::assertDownloaded('relação_discursos.xlsx', fn (SpeakerSpeechesExport $export) => $export->speakers->pluck('name')->all() === ['Sem temas', 'Com temas']);
    }

    public function test_themes_export_requires_a_selection(): void
    {
        $this->actingAs($this->user)
            ->get(route('speakers.download-speeches'))
            ->assertSessionHasErrors('ids');
    }
}
