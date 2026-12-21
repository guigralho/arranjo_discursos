<?php

namespace Tests\Feature;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\SendSpeakers;
use App\Models\Speaker;
use App\Models\User;
use App\Services\SpeakerRotationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SpeakerRotationTest extends TestCase
{
    use RefreshDatabase;

    private const CONGREGATION = 'Congregação Norte';

    private Schedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-10 09:00:00');
        $this->actingAs(User::factory()->forCongregation(self::CONGREGATION)->create());
        $this->schedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create(['month' => '2027-02-01']);
    }

    private function speaker(string $name, array $attributes = []): Speaker
    {
        return Speaker::factory()->forCongregation(self::CONGREGATION)->create(['name' => $name, ...$attributes]);
    }

    /**
     * Record a talk of the speaker: going out (send) or given here (receive).
     */
    private function talk(Speaker $speaker, string $date, string $direction = 'send', ?Schedule $schedule = null): void
    {
        $schedule ??= Schedule::factory()->forCongregation(self::CONGREGATION)->create();

        $direction === 'send'
            ? SendSpeakers::factory()->for($schedule)->create(['date' => $date, 'speaker_id' => $speaker->id])
            : ReceiveSpeakers::factory()->for($schedule)->create(['date' => $date, 'speaker_id' => $speaker->id, 'speaker' => $speaker->name]);
    }

    /**
     * @return list<string>
     */
    private function queueNames(): array
    {
        return app(SpeakerRotationService::class)->queueFor($this->schedule)->pluck('name')->all();
    }

    public function test_queue_starts_with_who_never_spoke_then_the_oldest_last_talk(): void
    {
        $recent = $this->speaker('Carlos');
        $this->talk($recent, '2026-12-01');
        $old = $this->speaker('Antônio');
        $this->talk($old, '2026-06-07');
        $this->speaker('Bruno');

        $this->assertSame(['Bruno', 'Antônio', 'Carlos'], $this->queueNames());
    }

    public function test_upcoming_talk_in_this_arrangement_does_not_count_as_the_last_talk(): void
    {
        $alreadyHere = $this->speaker('Davi');
        $this->talk($alreadyHere, '2026-03-01');
        $this->talk($alreadyHere, '2027-02-07', schedule: $this->schedule);
        $other = $this->speaker('Elias');
        $this->talk($other, '2026-05-03');

        $this->assertSame(['Davi', 'Elias'], $this->queueNames());
    }

    public function test_talk_given_in_our_congregation_counts_as_the_last_talk(): void
    {
        $spokeHere = $this->speaker('Fábio');
        $this->talk($spokeHere, '2026-12-19', 'receive');
        $spokeAway = $this->speaker('Gustavo');
        $this->talk($spokeAway, '2026-11-01');

        $this->assertSame(['Gustavo', 'Fábio'], $this->queueNames());
    }

    public function test_paused_speaker_is_left_out_until_the_pause_ends(): void
    {
        $this->speaker('Henrique', ['paused_until' => '2027-01-10']);
        $this->speaker('Igor', ['paused_until' => '2027-01-09']);

        $this->assertSame(['Igor'], $this->queueNames());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function directions(): array
    {
        return [
            'going to another congregation' => ['send'],
            'giving a talk here' => ['receive'],
        ];
    }

    #[DataProvider('directions')]
    public function test_speaker_already_designated_in_another_arrangement_is_left_out(string $direction): void
    {
        $this->talk($this->speaker('João'), '2027-01-24', $direction);
        $this->speaker('Lucas');

        $this->assertSame(['Lucas'], $this->queueNames());
    }

    public function test_talks_from_deleted_arrangements_are_ignored(): void
    {
        $deletedSchedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create();
        $speaker = $this->speaker('Marcos');
        $this->talk($speaker, '2026-12-20', schedule: $deletedSchedule);
        $this->talk($speaker, '2027-01-31', schedule: $deletedSchedule);
        $deletedSchedule->delete();
        $other = $this->speaker('Nelson');
        $this->talk($other, '2026-02-01');

        $this->assertSame(['Marcos', 'Nelson'], $this->queueNames());
    }

    public function test_ties_go_to_who_spoke_less_in_the_last_year_then_by_name(): void
    {
        $busier = $this->speaker('Abel');
        $this->talk($busier, '2026-04-05');
        $this->talk($busier, '2026-10-04');
        $quieter = $this->speaker('Zacarias');
        $this->talk($quieter, '2026-10-04');
        $sameAsQuieter = $this->speaker('Otávio');
        $this->talk($sameAsQuieter, '2026-10-04');

        $this->assertSame(['Otávio', 'Zacarias', 'Abel'], $this->queueNames());
    }

    public function test_speakers_of_other_congregations_are_never_suggested(): void
    {
        Speaker::factory()->forCongregation('Congregação Sul')->create(['name' => 'Paulo']);
        $this->speaker('Rafael');

        $this->assertSame(['Rafael'], $this->queueNames());
    }
}
