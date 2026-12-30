<?php

namespace App\Services;

use App\Models\Schedule;
use App\Models\Speech;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Knows when each theme was given (or is already arranged) in our congregation, so a theme is not
 * repeated within two years of a visit, before or after it. Cancelled visits free the theme again.
 */
class SpeechAvailabilityService
{
    /**
     * A theme should not be given here twice within this many years.
     */
    public const REPEAT_WINDOW_YEARS = 2;

    /**
     * Dates of each theme close enough to this arrangement's month to clash with one of its weeks,
     * leaving out the arrangement's own rows (the editor checks those live) and deleted arrangements.
     *
     * @return array<int, list<string>> speech id => dates (Y-m-d), oldest first
     */
    public function datesAround(Schedule $schedule): array
    {
        $month = Carbon::parse($schedule->month)->startOfMonth();

        return $this->talks()
            ->where('receive_speakers.schedule_id', '!=', $schedule->id)
            ->where('receive_speakers.date', '>', $month->copy()->subYears(self::REPEAT_WINDOW_YEARS)->toDateString())
            ->where('receive_speakers.date', '<', $month->copy()->endOfMonth()->addYears(self::REPEAT_WINDOW_YEARS)->toDateString())
            ->orderBy('receive_speakers.date')
            ->get(['receive_speakers.speech_id', 'receive_speakers.date'])
            ->groupBy('speech_id')
            ->map(fn ($rows) => $rows->pluck('date')->map(fn (string $date): string => substr($date, 0, 10))->values()->all())
            ->all();
    }

    /**
     * The other date of this theme nearest to the week, when it is less than the window away.
     */
    public function conflictFor(Schedule $schedule, int $speechId, Carbon $weekDate): ?Carbon
    {
        $nearest = $this->talks()
            ->where('receive_speakers.schedule_id', '!=', $schedule->id)
            ->where('receive_speakers.speech_id', $speechId)
            ->where('receive_speakers.date', '>', $weekDate->copy()->subYears(self::REPEAT_WINDOW_YEARS)->toDateString())
            ->where('receive_speakers.date', '<', $weekDate->copy()->addYears(self::REPEAT_WINDOW_YEARS)->toDateString())
            ->orderByRaw('abs(datediff(receive_speakers.date, ?))', [$weekDate->toDateString()])
            ->first()?->date;

        return $nearest ? Carbon::parse($nearest) : null;
    }

    /**
     * Keep only themes not given here after the given day, counting the ones already arranged.
     *
     * @param  Builder<Speech>  $speeches
     * @return Builder<Speech>
     */
    public function availableSince(Builder $speeches, Carbon $since): Builder
    {
        return $speeches->whereNotExists(
            fn (QueryBuilder $query) => $query->fromSub($this->talks(), 'talks')
                ->whereColumn('talks.speech_id', 'speeches.id')
                ->where('talks.date', '>', $since->toDateString())
        );
    }

    /**
     * Themes given in our congregation, from arrangements that were not deleted.
     */
    private function talks(): QueryBuilder
    {
        return DB::table('receive_speakers')
            ->join('schedules', 'schedules.id', '=', 'receive_speakers.schedule_id')
            ->whereNull('schedules.deleted_at')
            ->whereNotNull('receive_speakers.speech_id')
            ->where('receive_speakers.is_cancelled', false)
            ->where('receive_speakers.congregation_id', auth()->user()->congregation_id)
            ->select(['receive_speakers.speech_id', 'receive_speakers.date', 'receive_speakers.schedule_id']);
    }
}
