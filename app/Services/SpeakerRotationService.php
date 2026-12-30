<?php

namespace App\Services;

use App\Models\Schedule;
use App\Models\Speaker;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Decides which of our speakers should be offered next to a partner congregation.
 */
class SpeakerRotationService
{
    /**
     * Speakers available for the given arrangement, longest without a talk first.
     *
     * Paused speakers and speakers already designated after today in another arrangement are left out;
     * designations in this arrangement do not count, so its own speakers can still be offered.
     * Ties go to whoever spoke less in the last twelve months, then by name.
     *
     * @return Collection<int, Speaker>
     */
    public function queueFor(Schedule $schedule, ?Carbon $today = null): Collection
    {
        $today = ($today ?? today())->copy()->startOfDay();

        return Speaker::query()
            ->withSpeechHistory($today)
            ->withCount(['speeches' => fn ($query) => $query->usable()])
            ->where(fn (Builder $speakers) => $speakers
                ->whereNull('speakers.paused_until')
                ->orWhere('speakers.paused_until', '<', $today->toDateString()))
            ->whereNotExists(fn (QueryBuilder $talks) => $this->upcomingTalksElsewhere($talks, 'send_speakers', $schedule, $today))
            ->whereNotExists(fn (QueryBuilder $talks) => $this->upcomingTalksElsewhere($talks, 'receive_speakers', $schedule, $today))
            ->orderByRaw('last_speech_at is not null')
            ->orderBy('last_speech_at')
            ->orderBy('talks_last_year')
            ->orderBy('speakers.name')
            ->get();
    }

    /**
     * @param  'send_speakers'|'receive_speakers'  $table
     */
    private function upcomingTalksElsewhere(QueryBuilder $talks, string $table, Schedule $schedule, Carbon $today): void
    {
        $talks->selectRaw('1')
            ->from("{$table} as talks")
            ->join('schedules', 'schedules.id', '=', 'talks.schedule_id')
            ->whereNull('schedules.deleted_at')
            ->whereColumn('talks.speaker_id', 'speakers.id')
            ->where('talks.date', '>', $today->toDateString())
            ->where('talks.schedule_id', '!=', $schedule->id);

        Speaker::withoutCalledOff($talks, $table);
    }
}
