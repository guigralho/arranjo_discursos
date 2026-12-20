<?php

namespace Tests\Feature;

use App\Models\Schedule;
use App\Models\User;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    use RefreshDatabase;

    private const CONGREGATION = 'Congregação Norte';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->forCongregation(self::CONGREGATION)->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'formatted_month' => '01/2027',
            'congregation' => 'Jardim Leste',
            'day' => 'Domingo',
            'hour' => '09h30',
            'address' => 'Rua das Flores, 100',
            'contact' => 'Paulo Lima',
            'phone' => '(11) 98888-7777',
        ], $overrides);
    }

    public function test_creating_an_arrangement_generates_the_send_dates_from_the_meeting_day(): void
    {
        $response = $this->actingAs($this->user)->post(route('schedules.store'), $this->validPayload());

        $schedule = Schedule::sole();
        $response->assertRedirect(route('schedules.show', $schedule));
        $this->assertDatabaseHas('schedules', [
            'id' => $schedule->id,
            'congregation_id' => self::CONGREGATION,
            'month' => '2027-01-01',
            'day' => 'Domingo',
        ]);
        $this->assertSame(
            ['03/01/2027', '10/01/2027', '17/01/2027', '24/01/2027', '31/01/2027'],
            $schedule->toSend()->get()->pluck('date')->all(),
        );
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidArrangements(): array
    {
        return [
            'meeting day missing' => [['day' => null], 'day'],
            'meeting day not on a weekend' => [['day' => 'Segunda'], 'day'],
            'month not in mm/yyyy' => [['formatted_month' => '2027-01'], 'formatted_month'],
            'contact too long' => [['contact' => str_repeat('a', 256)], 'contact'],
        ];
    }

    #[DataProvider('invalidArrangements')]
    public function test_creating_an_arrangement_validates_the_input(array $overrides, string $invalidField): void
    {
        $this->actingAs($this->user)
            ->post(route('schedules.store'), $this->validPayload($overrides))
            ->assertSessionHasErrors($invalidField);

        $this->assertDatabaseEmpty('schedules');
    }

    public function test_creating_an_arrangement_reports_a_failed_save_instead_of_claiming_success(): void
    {
        Exceptions::fake();
        Schedule::saving(fn (): bool => false);

        $this->actingAs($this->user)
            ->from(route('schedules.create'))
            ->post(route('schedules.store'), $this->validPayload())
            ->assertRedirect(route('schedules.create'))
            ->assertSessionHasErrors('schedule')
            ->assertSessionMissing('message');

        $this->assertDatabaseEmpty('schedules');
        Exceptions::assertReported(Exception::class);
    }

    public function test_updating_an_arrangement_reports_a_failed_save_instead_of_claiming_success(): void
    {
        $schedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create(['congregation' => 'Jardim Leste']);
        Exceptions::fake();
        Schedule::saving(fn (): bool => false);

        $this->actingAs($this->user)
            ->from(route('schedules.show', $schedule))
            ->put(route('schedules.update', $schedule), $this->validPayload(['congregation' => 'Vila Oeste']))
            ->assertRedirect(route('schedules.show', $schedule))
            ->assertSessionHasErrors('schedule')
            ->assertSessionMissing('message');

        $this->assertDatabaseHas('schedules', ['id' => $schedule->id, 'congregation' => 'Jardim Leste']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function downloadRoutes(): array
    {
        return [
            'board pdf' => ['download-pdf', 'quadro.pdf'],
            'arrangement csv' => ['download-csv', 'schedule.csv'],
            'visiting speakers csv' => ['download-receive-speakers-csv', 'receive_speakers.csv'],
        ];
    }

    #[DataProvider('downloadRoutes')]
    public function test_downloads_the_files_of_our_arrangement(string $routeName, string $fileName): void
    {
        $schedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create();

        $this->actingAs($this->user)
            ->get(route($routeName, $schedule))
            ->assertDownload($fileName);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function downloadRouteNames(): array
    {
        return array_map(fn (array $case): array => [$case[0]], self::downloadRoutes());
    }

    #[DataProvider('downloadRouteNames')]
    public function test_downloads_of_another_congregations_arrangement_are_not_found(string $routeName): void
    {
        $foreignSchedule = Schedule::factory()->forCongregation('Congregação Sul')->create();

        $this->actingAs($this->user)
            ->get(route($routeName, $foreignSchedule))
            ->assertNotFound();
    }
}
