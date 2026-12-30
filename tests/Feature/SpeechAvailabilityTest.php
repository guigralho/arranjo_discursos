<?php

namespace Tests\Feature;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\Speech;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SpeechAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private const CONGREGATION = 'Congregação Norte';

    private User $user;

    private Schedule $schedule;

    private Speech $speech;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-10 09:00:00');
        $this->user = User::factory()->forCongregation(self::CONGREGATION)->create();
        $this->schedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create(['month' => '2027-02-01']);
        $this->speech = Speech::factory()->create(['number' => 40]);
    }

    private function givenHere(string $date, ?Speech $speech = null, ?Schedule $schedule = null): ReceiveSpeakers
    {
        return ReceiveSpeakers::factory()
            ->for($schedule ?? Schedule::factory()->forCongregation(self::CONGREGATION))
            ->create(['date' => $date, 'speech_id' => ($speech ?? $this->speech)->id, 'speaker' => 'Visitante']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $weeks
     */
    private function saveReceive(array $weeks): TestResponse
    {
        return $this->actingAs($this->user)->post(route('schedules.save-receive', $this->schedule), ['weeks' => $weeks]);
    }

    public function test_arrangement_gets_the_dates_of_each_theme_within_two_years_of_its_month(): void
    {
        $this->givenHere('2025-02-01');
        $this->givenHere('2025-02-02');
        $this->givenHere('2028-06-10');
        $this->givenHere('2029-03-01');
        $this->givenHere('2027-02-06', schedule: $this->schedule);
        $deletedSchedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create();
        $this->givenHere('2026-05-05', schedule: $deletedSchedule);
        $this->actingAs($this->user);
        $deletedSchedule->delete();
        $this->givenHere('2026-06-06', schedule: Schedule::factory()->forCongregation('Congregação Sul')->create());

        $this->get(route('schedules.show', $this->schedule))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Schedule/Show')
                ->where('speechDates', [$this->speech->id => ['2025-02-02', '2028-06-10']]));
    }

    public function test_theme_given_less_than_two_years_before_needs_confirmation(): void
    {
        $this->givenHere('2025-06-14');

        $this->saveReceive([['date' => '06/02/2027', 'speech' => $this->speech->id]])
            ->assertSessionHasErrors(['weeks.0.speech' => 'Este tema foi feito aqui em 14/06/2025. Marque “Repetir mesmo assim” para manter.']);

        $this->assertSame(0, ReceiveSpeakers::withoutGlobalScopes()->where('schedule_id', $this->schedule->id)->count());
    }

    public function test_theme_already_arranged_later_also_needs_confirmation(): void
    {
        $this->givenHere('2027-08-07');

        $this->saveReceive([['date' => '06/02/2027', 'speech' => $this->speech->id]])
            ->assertSessionHasErrors(['weeks.0.speech' => 'Este tema já está agendado para 07/08/2027. Marque “Repetir mesmo assim” para manter.']);
    }

    public function test_confirmed_repeat_is_saved(): void
    {
        $this->givenHere('2025-06-14');

        $this->saveReceive([['date' => '06/02/2027', 'speech' => $this->speech->id, 'repeat_confirmed' => true]])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('receive_speakers', ['schedule_id' => $this->schedule->id, 'speech_id' => $this->speech->id]);
    }

    public function test_theme_given_exactly_two_years_before_is_free(): void
    {
        $this->givenHere('2025-02-06');

        $this->saveReceive([['date' => '06/02/2027', 'speech' => $this->speech->id]])
            ->assertSessionHasNoErrors();
    }

    public function test_saving_again_without_changing_the_theme_does_not_ask_again(): void
    {
        $this->givenHere('2025-06-14');
        $row = $this->givenHere('2027-02-06', schedule: $this->schedule);

        $this->saveReceive([['id' => $row->id, 'date' => '06/02/2027', 'speech' => $this->speech->id, 'speaker' => 'Outro nome']])
            ->assertSessionHasNoErrors();
    }

    public function test_same_theme_twice_in_the_arrangement_needs_confirmation_on_the_second_week(): void
    {
        $this->saveReceive([
            ['date' => '06/02/2027', 'speech' => $this->speech->id],
            ['date' => '13/02/2027', 'speech' => $this->speech->id],
        ])->assertSessionHasErrors(['weeks.1.speech' => 'Este tema também está em 06/02 neste arranjo. Marque “Repetir mesmo assim” para manter.'])
            ->assertSessionDoesntHaveErrors('weeks.0.speech');
    }

    public function test_available_filter_ignores_deleted_arrangements_and_keeps_out_arranged_themes(): void
    {
        $arranged = Speech::factory()->create(['number' => 41]);
        $givenRecently = Speech::factory()->create(['number' => 42]);
        $this->givenHere('2027-03-06', $arranged);
        $this->givenHere('2025-06-14', $givenRecently);
        $deletedSchedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create();
        $this->givenHere('2026-05-05', schedule: $deletedSchedule);
        $this->actingAs($this->user);
        $deletedSchedule->delete();

        $this->get(route('speeches.index', ['moreThan2Years' => 'true', 'orderField' => 'number', 'orderDir' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('list.total', 1)
                ->where('list.data.0.number', 40)
                ->where('list.data.0.last_made', null));
    }
}
