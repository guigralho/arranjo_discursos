<?php

namespace Tests\Feature;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\SendSpeakers;
use App\Models\Speaker;
use App\Models\Speech;
use App\Models\User;
use App\Services\ScheduleOfferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_offer_pdf_lists_our_speakers_and_only_the_dates_without_an_invitation(): void
    {
        $this->actingAs($this->user);
        $withThemes = $this->speaker('Com temas');
        $withThemes->speeches()->attach([
            Speech::factory()->create(['number' => 12, 'theme' => 'Tema doze'])->id,
            Speech::factory()->create(['number' => 9, 'theme' => 'Tema marcado para não usar', 'do_not_use' => true])->id,
        ]);
        $withoutThemes = $this->speaker('Sem temas');
        ReceiveSpeakers::factory()->for($this->schedule)->create(['date' => '2027-02-06']);
        ReceiveSpeakers::factory()->for($this->schedule)->create(['date' => '2027-02-13', 'is_guest' => true]);
        ReceiveSpeakers::factory()->for(Schedule::factory()->forCongregation(self::CONGREGATION))->create(['date' => '2027-02-20']);

        $offer = app(ScheduleOfferService::class)->offerFor($this->schedule, [$withoutThemes->id, $withThemes->id]);
        $html = view('pdfs.pedido', $offer)->render();

        $this->assertSame([['date' => '06/02/2027', 'weekday' => 'sábado']], $offer['ourDates']);
        $this->assertStringNotContainsString('13/02/2027', $html);
        $this->assertStringNotContainsString('20/02/2027', $html);
        $this->assertStringNotContainsString('Tema marcado para não usar', $html);
        $this->assertStringNotContainsString('últimos 2 anos', $html);
        $this->assertMatchesRegularExpression('/1\) Sem temas.*Nenhum tema cadastrado.*2\) Com temas.*Tema doze/s', $html);
    }

    public function test_offer_pdf_is_downloaded(): void
    {
        $speaker = $this->speaker('Orador');

        $this->actingAs($this->user)
            ->get(route('schedules.offer.pdf', ['schedule' => $this->schedule, 'ids' => [$speaker->id]]))
            ->assertDownload('pedido-vila-esperanca-02-2027.pdf');
    }
}
