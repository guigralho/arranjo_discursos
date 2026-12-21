<?php

namespace App\Services;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\Speaker;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds the monthly offer sent to the partner congregation: our speakers with the themes
 * they prepared and the meeting dates on which we need one of their speakers.
 */
class ScheduleOfferService
{
    /**
     * @param  list<int>  $speakerIds
     * @return array{
     *     schedule: Schedule,
     *     congregation: string,
     *     speakers: Collection<int, Speaker>,
     *     ourDates: list<array{date: string, weekday: string}>,
     * }
     */
    public function offerFor(Schedule $schedule, array $speakerIds): array
    {
        return [
            'schedule' => $schedule,
            'congregation' => auth()->user()->congregationName(),
            'speakers' => $this->speakersInOrder($speakerIds),
            'ourDates' => $schedule->toReceive()->where('is_guest', false)->get()
                ->map(fn (ReceiveSpeakers $row): array => [
                    'date' => $row->date,
                    'weekday' => Carbon::createFromFormat('d/m/Y', $row->date)->locale('pt_BR')->translatedFormat('l'),
                ])
                ->all(),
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
     * @return Collection<int, Speaker>
     */
    private function speakersInOrder(array $speakerIds): Collection
    {
        return Speaker::query()
            ->with(['speeches' => fn ($query) => $query->usable()->select('speeches.id', 'number', 'theme')])
            ->whereKey($speakerIds)
            ->get()
            ->sortBy(fn (Speaker $speaker) => array_search($speaker->id, $speakerIds))
            ->values();
    }
}
