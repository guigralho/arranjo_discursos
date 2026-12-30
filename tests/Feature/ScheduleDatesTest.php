<?php

namespace Tests\Feature;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\SendSpeakers;
use App\Models\Speaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleDatesTest extends TestCase
{
    use RefreshDatabase;

    private const CONGREGATION = 'Congregação Norte';

    private User $user;

    private Speaker $speaker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-10 09:00:00');
        $this->user = User::factory()->forCongregation(self::CONGREGATION)->create(['meeting_day' => 6]);
        $this->speaker = Speaker::factory()->forCongregation(self::CONGREGATION)->create();
        $this->actingAs($this->user);
    }

    /**
     * @param  list<string>  $sendDates
     * @param  list<string>  $receiveDates
     */
    private function schedule(string $month, string $day, array $sendDates, array $receiveDates = []): Schedule
    {
        $schedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create(['month' => $month, 'day' => $day]);
        foreach ($sendDates as $date) {
            SendSpeakers::factory()->for($schedule)->create(['date' => $date]);
        }
        foreach ($receiveDates as $date) {
            ReceiveSpeakers::factory()->for($schedule)->create(['date' => $date]);
        }

        return $schedule;
    }

    private function update(Schedule $schedule, string $formattedMonth, string $day): void
    {
        $this->actingAs($this->user)->put(route('schedules.update', $schedule), [
            'formatted_month' => $formattedMonth,
            'congregation' => $schedule->congregation,
            'day' => $day,
        ])->assertSessionHasNoErrors();
    }

    /**
     * @return list<string>
     */
    private function dates(Schedule $schedule, string $relation): array
    {
        return $schedule->{$relation}()->get()
            ->map(fn ($row) => $row->getRawOriginal('date'))
            ->map(fn (string $date) => substr($date, 0, 10))
            ->sort()->values()->all();
    }

    public function test_changing_their_meeting_day_moves_the_send_dates_and_keeps_who_was_placed(): void
    {
        $schedule = $this->schedule('2027-02-01', 'Domingo', ['2027-02-07', '2027-02-14', '2027-02-21', '2027-02-28']);
        $placed = $schedule->toSend()->get()->first(fn ($row) => $row->date === '07/02/2027');
        $placed->update(['speaker_id' => $this->speaker->id]);
        $placed->forceFill(['status' => SendSpeakers::STATUS_CONFIRMED])->save();

        $this->update($schedule, '02/2027', 'Sábado');

        $this->assertSame(['2027-02-06', '2027-02-13', '2027-02-20', '2027-02-27'], $this->dates($schedule, 'toSend'));
        $placed->refresh();
        $this->assertSame('06/02/2027', $placed->date);
        $this->assertSame($this->speaker->id, $placed->speaker_id);
        $this->assertSame(SendSpeakers::STATUS_PENDING, $placed->status);
    }

    public function test_changing_the_month_moves_send_and_receive_dates(): void
    {
        $schedule = $this->schedule('2027-02-01', 'Domingo', ['2027-02-07', '2027-02-14'], ['2027-02-06', '2027-02-13']);

        $this->update($schedule, '05/2027', 'Domingo');

        $this->assertSame(['2027-05-02', '2027-05-09', '2027-05-16', '2027-05-23', '2027-05-30'], $this->dates($schedule, 'toSend'));
        $this->assertSame(['2027-05-01', '2027-05-08', '2027-05-15', '2027-05-22', '2027-05-29'], $this->dates($schedule, 'toReceive'));
    }

    public function test_past_dates_stay_as_they_were(): void
    {
        $this->travelTo('2027-02-15 09:00:00');
        $schedule = $this->schedule('2027-02-01', 'Domingo', ['2027-02-07', '2027-02-14', '2027-02-21', '2027-02-28']);

        $this->update($schedule, '02/2027', 'Sábado');

        $this->assertSame(['2027-02-07', '2027-02-14', '2027-02-20', '2027-02-27'], $this->dates($schedule, 'toSend'));
    }

    public function test_with_fewer_days_empty_rows_go_and_filled_rows_stay(): void
    {
        $schedule = $this->schedule('2027-05-01', 'Domingo', ['2027-05-02', '2027-05-09', '2027-05-16', '2027-05-23', '2027-05-30']);
        $schedule->toSend()->get()->each(fn ($row) => $row->update(['speaker_id' => $this->speaker->id]));
        $empty = $this->schedule('2027-05-01', 'Domingo', ['2027-05-02', '2027-05-09', '2027-05-16', '2027-05-23', '2027-05-30']);

        $this->update($schedule, '06/2027', 'Domingo');
        $this->update($empty, '06/2027', 'Domingo');

        $this->assertSame(['2027-05-30', '2027-06-06', '2027-06-13', '2027-06-20', '2027-06-27'], $this->dates($schedule, 'toSend'));
        $this->assertSame(['2027-06-06', '2027-06-13', '2027-06-20', '2027-06-27'], $this->dates($empty, 'toSend'));
    }

    public function test_changing_our_meeting_day_moves_only_upcoming_receive_dates_and_never_deletes_filled_rows(): void
    {
        $this->travelTo('2027-01-26 09:00:00');
        $january = $this->schedule('2027-01-01', 'Domingo', [], ['2027-01-23', '2027-01-30']);
        $january->toReceive()->get()->each(fn ($row) => $row->update(['speaker' => 'Visitante']));
        $february = $this->schedule('2027-02-01', 'Domingo', [], ['2027-02-06', '2027-02-13']);

        $this->actingAs($this->user)->patch(route('profile.update'), [
            'name' => $this->user->name,
            'email' => $this->user->email,
            'meeting_day' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['2027-01-23', '2027-01-30'], $this->dates($january, 'toReceive'));
        $this->assertSame(['2027-02-01', '2027-02-08', '2027-02-15', '2027-02-22'], $this->dates($february, 'toReceive'));
    }
}
