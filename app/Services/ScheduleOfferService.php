<?php

namespace App\Services;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\Speaker;
use App\Models\Speech;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

/**
 * Builds the monthly offer sent to the partner congregation: our speakers with the themes
 * they prepared, our meeting dates for their speakers, and the themes already given here recently.
 */
class ScheduleOfferService
{
    /**
     * How far back a theme given here should not be repeated.
     */
    public const RECENT_THEMES_YEARS = 2;

    /**
     * @param  list<int>  $speakerIds
     * @return array{
     *     schedule: Schedule,
     *     congregation: string,
     *     speakers: \Illuminate\Support\Collection<int, Speaker>,
     *     ourDates: list<array{date: string, weekday: string}>,
     *     recentSpeeches: \Illuminate\Support\Collection<int, array{number: int, theme: string, last_date: string}>,
     * }
     */
    public function offerFor(Schedule $schedule, array $speakerIds, ?Carbon $today = null): array
    {
        return [
            'schedule' => $schedule,
            'congregation' => auth()->user()->congregationName(),
            'speakers' => $this->speakersInOrder($speakerIds),
            'ourDates' => $schedule->toReceive()->get()
                ->map(fn (ReceiveSpeakers $row): array => [
                    'date' => $row->date,
                    'weekday' => Carbon::createFromFormat('d/m/Y', $row->date)->locale('pt_BR')->translatedFormat('l'),
                ])
                ->all(),
            'recentSpeeches' => $this->recentSpeeches($today ?? today()),
        ];
    }

    /**
     * Record which speakers were offered and when, so the arrangement shows the offer went out.
     *
     * @param  list<int>  $speakerIds
     */
    public function recordOffer(Schedule $schedule, array $speakerIds): void
    {
        $schedule->offered_speaker_ids = array_map('intval', $speakerIds);
        $schedule->offer_sent_at = now();
        $schedule->save();
    }

    /**
     * @param  list<int>  $speakerIds
     * @return \Illuminate\Support\Collection<int, Speaker>
     */
    private function speakersInOrder(array $speakerIds): \Illuminate\Support\Collection
    {
        return Speaker::query()
            ->with(['speeches' => fn ($query) => $query->usable()->select('speeches.id', 'number', 'theme')])
            ->whereKey($speakerIds)
            ->get()
            ->sortBy(fn (Speaker $speaker) => array_search($speaker->id, $speakerIds))
            ->values();
    }

    /**
     * Themes given in our congregation from two years ago onwards, including the ones already arranged.
     *
     * @return \Illuminate\Support\Collection<int, array{number: int, theme: string, last_date: string}>
     */
    private function recentSpeeches(Carbon $today): \Illuminate\Support\Collection
    {
        $lastDates = ReceiveSpeakers::query()
            ->join('schedules', 'schedules.id', '=', 'receive_speakers.schedule_id')
            ->whereNull('schedules.deleted_at')
            ->whereNotNull('receive_speakers.speech_id')
            ->where('receive_speakers.date', '>=', $today->copy()->subYears(self::RECENT_THEMES_YEARS)->toDateString())
            ->groupBy('receive_speakers.speech_id')
            ->selectRaw('receive_speakers.speech_id, max(receive_speakers.date) as last_date')
            ->pluck('last_date', 'speech_id');

        /** @var Collection<int, Speech> $speeches */
        $speeches = Speech::query()->whereKey($lastDates->keys())->orderBy('number')->get();

        return $speeches->map(fn (Speech $speech): array => [
            'number' => $speech->number,
            'theme' => $speech->theme,
            'last_date' => Carbon::parse($lastDates[$speech->id])->format('d/m/Y'),
        ])->values()->toBase();
    }
}
