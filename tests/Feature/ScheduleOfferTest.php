<?php

namespace Tests\Feature;

use App\Exports\ScheduleOfferExport;
use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\SendSpeakers;
use App\Models\Speaker;
use App\Models\Speech;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScheduleOfferTest extends TestCase
{
    use RefreshDatabase;

    private const CONGREGATION = 'Congregação Norte';

    private User $user;

    private Schedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-10 09:00:00');
        $this->user = User::factory()->forCongregation(self::CONGREGATION)->create();
        $this->schedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create([
            'congregation' => 'Vila Esperança',
            'month' => '2027-02-01',
        ]);
    }

    private function speaker(string $name): Speaker
    {
        return Speaker::factory()->forCongregation(self::CONGREGATION)->create(['name' => $name]);
    }

    public function test_offer_lists_the_open_slots_and_the_speakers_in_rotation_order(): void
    {
        SendSpeakers::factory()->for($this->schedule)->count(3)->create();
        $spokeRecently = $this->speaker('Recente');
        SendSpeakers::factory()
            ->for(Schedule::factory()->forCongregation(self::CONGREGATION))
            ->create(['date' => '2026-12-06', 'speaker_id' => $spokeRecently->id]);
        $neverSpoke = $this->speaker('Nunca');
        $neverSpoke->speeches()->attach(Speech::factory()->count(2)->create());

        $this->actingAs($this->user)
            ->getJson(route('schedules.offer.show', $this->schedule))
            ->assertOk()
            ->assertJsonPath('slots', 3)
            ->assertJsonPath('candidates.0.name', 'Nunca')
            ->assertJsonPath('candidates.0.last_speech_at', null)
            ->assertJsonPath('candidates.0.speeches_count', 2)
            ->assertJsonPath('candidates.1.name', 'Recente')
            ->assertJsonPath('candidates.1.last_speech_at', '2026-12-06');
    }

    public function test_recording_the_offer_keeps_the_speakers_in_order_and_the_time(): void
    {
        $first = $this->speaker('Primeiro');
        $second = $this->speaker('Segundo');

        $this->actingAs($this->user)
            ->postJson(route('schedules.offer.store', $this->schedule), ['ids' => [$second->id, $first->id]])
            ->assertOk();

        $this->schedule->refresh();
        $this->assertSame([$second->id, $first->id], $this->schedule->offered_speaker_ids);
        $this->assertTrue($this->schedule->offer_sent_at->equalTo(now()));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function offerRoutesTakingSpeakers(): array
    {
        return [
            'record' => ['schedules.offer.store'],
            'spreadsheet' => ['schedules.offer.excel'],
            'pdf' => ['schedules.offer.pdf'],
        ];
    }

    #[DataProvider('offerRoutesTakingSpeakers')]
    public function test_offer_rejects_speakers_of_another_congregation(string $routeName): void
    {
        $foreignSpeaker = Speaker::factory()->forCongregation('Congregação Sul')->create();
        $method = $routeName === 'schedules.offer.store' ? 'postJson' : 'getJson';

        $this->actingAs($this->user)
            ->{$method}(route($routeName, ['schedule' => $this->schedule, 'ids' => [$foreignSpeaker->id]]), ['ids' => [$foreignSpeaker->id]])
            ->assertJsonValidationErrors('ids.0');

        $this->assertNull($this->schedule->refresh()->offer_sent_at);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function offerRoutes(): array
    {
        return [
            'candidates' => ['schedules.offer.show', 'getJson'],
            'record' => ['schedules.offer.store', 'postJson'],
            'spreadsheet' => ['schedules.offer.excel', 'getJson'],
            'pdf' => ['schedules.offer.pdf', 'getJson'],
        ];
    }

    #[DataProvider('offerRoutes')]
    public function test_offer_of_another_congregations_arrangement_is_not_found(string $routeName, string $method): void
    {
        $foreignSchedule = Schedule::factory()->forCongregation('Congregação Sul')->create();
        $speaker = $this->speaker('Nosso');

        $this->actingAs($this->user)
            ->{$method}(route($routeName, ['schedule' => $foreignSchedule, 'ids' => [$speaker->id]]), ['ids' => [$speaker->id]])
            ->assertNotFound();
    }

    public function test_offer_spreadsheet_has_our_speakers_our_dates_and_recent_themes(): void
    {
        Excel::fake();
        $this->actingAs($this->user);
        $withThemes = $this->speaker('Com temas');
        $withThemes->speeches()->attach([
            Speech::factory()->create(['number' => 12, 'theme' => 'Doze'])->id,
            Speech::factory()->create(['number' => 7, 'theme' => 'Sete'])->id,
            Speech::factory()->create(['number' => 9, 'theme' => 'Não usar', 'do_not_use' => true])->id,
        ]);
        $withoutThemes = $this->speaker('Sem temas');
        ReceiveSpeakers::factory()->for($this->schedule)->create(['date' => '2027-02-06']);
        $this->givenHere(Speech::factory()->create(['number' => 30, 'theme' => 'Exatos dois anos']), '2025-01-10');
        $this->givenHere(Speech::factory()->create(['number' => 31, 'theme' => 'Mais antigo']), '2025-01-09');
        $this->givenHere(Speech::factory()->create(['number' => 32, 'theme' => 'Já arranjado']), '2027-02-13');
        $deletedSchedule = Schedule::factory()->forCongregation(self::CONGREGATION)->create();
        $this->givenHere(Speech::factory()->create(['number' => 33, 'theme' => 'Arranjo excluído']), '2026-06-06', $deletedSchedule);
        $deletedSchedule->delete();

        $this->get(route('schedules.offer.excel', ['schedule' => $this->schedule, 'ids' => [$withoutThemes->id, $withThemes->id]]))
            ->assertOk();

        Excel::assertDownloaded('pedido-vila-esperanca-02-2027.xlsx', function (ScheduleOfferExport $export): bool {
            [$speakers, $ourDates, $recentThemes] = $export->sheets();

            return $speakers->array() === [
                ['Sem temas', null, 'Nenhum tema cadastrado'],
                ['Com temas', 7, 'Sete'],
                [null, 12, 'Doze'],
            ]
                && $ourDates->array() === [['06/02/2027', 'sábado', null, null]]
                && $recentThemes->array() === [
                    [30, 'Exatos dois anos', '10/01/2025'],
                    [32, 'Já arranjado', '13/02/2027'],
                ];
        });
    }

    public function test_offer_pdf_is_downloaded(): void
    {
        $speaker = $this->speaker('Orador');

        $this->actingAs($this->user)
            ->get(route('schedules.offer.pdf', ['schedule' => $this->schedule, 'ids' => [$speaker->id]]))
            ->assertDownload('pedido-vila-esperanca-02-2027.pdf');
    }

    private function givenHere(Speech $speech, string $date, ?Schedule $schedule = null): void
    {
        ReceiveSpeakers::factory()
            ->for($schedule ?? Schedule::factory()->forCongregation(self::CONGREGATION))
            ->create(['date' => $date, 'speech_id' => $speech->id, 'speaker' => 'Visitante']);
    }
}
