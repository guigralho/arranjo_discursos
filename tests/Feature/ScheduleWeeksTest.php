<?php

namespace Tests\Feature;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\SendSpeakers;
use App\Models\Speaker;
use App\Models\Speech;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScheduleWeeksTest extends TestCase
{
    use RefreshDatabase;

    private const CONGREGATION = 'Congregação Norte';

    private User $user;

    private Schedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->forCongregation(self::CONGREGATION)->create();
        $this->schedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create();
    }

    /**
     * @return array<string, array{0: string, 1: class-string}>
     */
    public static function weekRoutes(): array
    {
        return [
            'send' => ['schedules.save-send', SendSpeakers::class],
            'receive' => ['schedules.save-receive', ReceiveSpeakers::class],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function weekRouteNames(): array
    {
        return array_map(fn (array $case): array => [$case[0]], self::weekRoutes());
    }

    /**
     * @param  class-string<SendSpeakers|ReceiveSpeakers>  $rowModel
     */
    #[DataProvider('weekRoutes')]
    public function test_saving_without_weeks_is_rejected_and_keeps_the_rows(string $routeName, string $rowModel): void
    {
        $row = $rowModel::factory()->for($this->schedule)->create();

        $this->actingAs($this->user)
            ->post(route($routeName, $this->schedule))
            ->assertSessionHasErrors('weeks');

        $this->assertModelExists($row);
    }

    /**
     * @param  class-string<SendSpeakers|ReceiveSpeakers>  $rowModel
     */
    #[DataProvider('weekRoutes')]
    public function test_saving_updates_kept_rows_creates_new_ones_and_deletes_the_rest(string $routeName, string $rowModel): void
    {
        $keptRow = $rowModel::factory()->for($this->schedule)->create(['date' => '2027-01-03']);
        $removedRow = $rowModel::factory()->for($this->schedule)->create(['date' => '2027-01-10']);
        $speech = Speech::factory()->create();

        $this->actingAs($this->user)
            ->post(route($routeName, $this->schedule), [
                'weeks' => [
                    ['id' => $keptRow->id, 'date' => '03/01/2027', 'speech' => $speech->id],
                    ['date' => '17/01/2027'],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('schedules.show', $this->schedule));

        $table = $keptRow->getTable();
        $this->assertDatabaseHas($table, ['id' => $keptRow->id, 'speech_id' => $speech->id, 'date' => '2027-01-03']);
        $this->assertDatabaseHas($table, [
            'schedule_id' => $this->schedule->id,
            'congregation_id' => self::CONGREGATION,
            'date' => '2027-01-17',
        ]);
        $this->assertModelMissing($removedRow);
        $this->assertDatabaseCount($table, 2);
    }

    /**
     * @param  class-string<SendSpeakers|ReceiveSpeakers>  $rowModel
     */
    #[DataProvider('weekRoutes')]
    public function test_saving_rejects_a_row_from_another_arrangement(string $routeName, string $rowModel): void
    {
        $otherArrangementRow = $rowModel::factory()
            ->for(Schedule::factory()->forCongregation(self::CONGREGATION))
            ->create(['date' => '2027-02-07']);

        $this->actingAs($this->user)
            ->post(route($routeName, $this->schedule), [
                'weeks' => [['id' => $otherArrangementRow->id, 'date' => '03/01/2027']],
            ])
            ->assertSessionHasErrors('weeks.0.id');

        $this->assertDatabaseHas($otherArrangementRow->getTable(), [
            'id' => $otherArrangementRow->id,
            'schedule_id' => $otherArrangementRow->schedule_id,
            'date' => '2027-02-07',
        ]);
    }

    #[DataProvider('weekRouteNames')]
    public function test_saving_another_congregations_arrangement_is_not_found(string $routeName): void
    {
        $foreignSchedule = Schedule::factory()->forCongregation('Congregação Sul')->create();

        $this->actingAs($this->user)
            ->post(route($routeName, $foreignSchedule), ['weeks' => [['date' => '03/01/2027']]])
            ->assertNotFound();
    }

    public function test_send_weeks_store_our_speaker(): void
    {
        $row = SendSpeakers::factory()->for($this->schedule)->create(['date' => '2027-01-03']);
        $speaker = Speaker::factory()->forCongregation(self::CONGREGATION)->create();

        $this->actingAs($this->user)
            ->post(route('schedules.save-send', $this->schedule), [
                'weeks' => [['id' => $row->id, 'date' => '03/01/2027', 'speaker' => $speaker->id]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('send_speakers', ['id' => $row->id, 'speaker_id' => $speaker->id]);
    }

    public function test_send_weeks_reject_a_speaker_from_another_congregation(): void
    {
        $row = SendSpeakers::factory()->for($this->schedule)->create();
        $foreignSpeaker = Speaker::factory()->forCongregation('Congregação Sul')->create();

        $this->actingAs($this->user)
            ->post(route('schedules.save-send', $this->schedule), [
                'weeks' => [['id' => $row->id, 'date' => '03/01/2027', 'speaker' => $foreignSpeaker->id]],
            ])
            ->assertSessionHasErrors('weeks.0.speaker');

        $this->assertDatabaseHas('send_speakers', ['id' => $row->id, 'speaker_id' => null]);
    }

    public function test_receive_weeks_store_the_visiting_speaker_and_invitation_flag(): void
    {
        $row = ReceiveSpeakers::factory()->for($this->schedule)->create(['date' => '2027-01-05']);

        $this->actingAs($this->user)
            ->post(route('schedules.save-receive', $this->schedule), [
                'weeks' => [['id' => $row->id, 'date' => '05/01/2027', 'speaker' => 'Carlos Souza', 'is_guest' => true]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('receive_speakers', ['id' => $row->id, 'speaker' => 'Carlos Souza', 'is_guest' => true]);
    }

    public function test_receive_weeks_link_our_own_speaker_with_the_registered_name(): void
    {
        $row = ReceiveSpeakers::factory()->for($this->schedule)->create(['date' => '2027-01-05']);
        $ourSpeaker = Speaker::factory()->forCongregation(self::CONGREGATION)->create(['name' => 'Davi Moreira']);

        $this->actingAs($this->user)
            ->post(route('schedules.save-receive', $this->schedule), [
                'weeks' => [['id' => $row->id, 'date' => '05/01/2027', 'speaker_id' => $ourSpeaker->id, 'speaker' => 'Davi']],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('receive_speakers', ['id' => $row->id, 'speaker_id' => $ourSpeaker->id, 'speaker' => 'Davi Moreira']);
    }

    public function test_receive_weeks_reject_a_speaker_from_another_congregation(): void
    {
        $row = ReceiveSpeakers::factory()->for($this->schedule)->create();
        $foreignSpeaker = Speaker::factory()->forCongregation('Congregação Sul')->create();

        $this->actingAs($this->user)
            ->post(route('schedules.save-receive', $this->schedule), [
                'weeks' => [['id' => $row->id, 'date' => '03/01/2027', 'speaker_id' => $foreignSpeaker->id]],
            ])
            ->assertSessionHasErrors('weeks.0.speaker_id');

        $this->assertDatabaseHas('receive_speakers', ['id' => $row->id, 'speaker_id' => null]);
    }
}
