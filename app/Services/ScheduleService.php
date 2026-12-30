<?php

namespace App\Services;

use App\Models\Schedule;
use App\Models\Speaker;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ScheduleService
{
    /**
     * Meeting days an arrangement can have, as Carbon weekdays.
     */
    private const WEEKDAYS = ['Sábado' => Carbon::SATURDAY, 'Domingo' => Carbon::SUNDAY];

    public function __construct(
        public Schedule $schedule,
    ) {}

    /**
     * @return Builder|Builder[]|Collection|Model|null
     */
    public function findScheduleById($userId)
    {
        return $this->query()->find($userId);
    }

    /**
     * @return Builder
     */
    private function query()
    {
        return $this->schedule->query();
    }

    /**
     * @return Builder
     */
    public function list(array $search = [])
    {
        $searchString = data_get($search, 'searchString', false);
        $searchDate = data_get($search, 'searchDate', false);
        $query = $this->query();

        if ($searchString) {
            $query = $query->where(function ($query) use ($searchString) {
                return $query->where('congregation', 'like', "%{$searchString}%");
            });
        }

        if ($searchDate) {
            $query = $query->where('month', dateConverter($searchDate));
        }

        return $query;
    }

    /**
     * @return array
     */
    public function update(Schedule $schedule)
    {
        return $this->create($schedule);
    }

    /**
     * @return array
     */
    public function create(Schedule $schedule)
    {

        try {
            DB::transaction(function () use ($schedule) {
                if (! is_null($schedule->month)) {
                    $schedule->month = dateConverter($schedule->month);
                }

                $isExisting = $schedule->exists;
                $monthChanged = $isExisting && $schedule->isDirty('month');
                $oldDay = $schedule->getOriginal('day');
                $dayChanged = $isExisting && $schedule->isDirty('day');

                if (! $schedule->save()) {
                    throw new Exception('Erro ao inserir no banco de dados');
                }

                $this->saveReceiveDates($schedule);

                if ($monthChanged || $dayChanged) {
                    $this->realignAfterChange($schedule, $monthChanged, $oldDay);
                }

                return true;
            });

        } catch (Exception $exception) {
            report($exception);

            $errors = json_decode($exception->getMessage(), true);
            if (isset($errors['errors'])) {
                return ['success' => false, 'message' => $errors['errors']];
            } else {
                return ['success' => false, 'message' => $exception->getMessage()];
            }
        }

        return ['success' => true, 'message' => 'Registro salvo com sucesso'];
    }

    public function saveReceiveDates(Schedule $schedule)
    {
        $dt = Carbon::parse($schedule->month);
        $dt2 = Carbon::parse($schedule->month)->lastOfMonth();

        if (! $schedule->toSend()->exists()) {
            foreach ($dt->daysUntil($dt2) as $item) {
                if ($schedule->day == 'Sábado' && $item->dayOfWeek === Carbon::SATURDAY) {
                    $schedule->toSend()->create([
                        'date' => $item->format('Y-m-d'),
                    ]);
                } elseif ($schedule->day == 'Domingo' && $item->dayOfWeek === Carbon::SUNDAY) {
                    $schedule->toSend()->create([
                        'date' => $item->format('Y-m-d'),
                    ]);
                }
            }
        }

        if (! $schedule->toReceive()->exists() && request()->user()->meeting_day != '') {
            foreach ($dt->daysUntil($dt2) as $item) {
                if ($item->dayOfWeek === request()->user()->meeting_day) {
                    $schedule->toReceive()->create([
                        'date' => $item->format('Y-m-d'),
                    ]);
                }
            }
        }

    }

    /**
     * Their meeting day or the month changed: move the send dates to the new days and, for a new month,
     * the receive dates too. Rows already filled in are kept.
     */
    private function realignAfterChange(Schedule $schedule, bool $monthChanged, ?string $oldDay): void
    {
        $newWeekday = self::WEEKDAYS[$schedule->day] ?? null;
        $oldWeekday = self::WEEKDAYS[$oldDay] ?? null;

        if ($newWeekday !== null) {
            $this->realignDates(
                $schedule,
                'toSend',
                $newWeekday,
                $monthChanged || $oldWeekday === null ? null : fn (Carbon $date): bool => $date->dayOfWeek === $oldWeekday,
            );
        }

        $meetingDay = auth()->user()?->meeting_day;
        if ($monthChanged && $meetingDay !== null && $meetingDay !== '') {
            $this->realignDates($schedule, 'toReceive', (int) $meetingDay);
        }
    }

    /**
     * Put the arrangement's rows on the given weekday of its month, from today on:
     * - past rows are never touched, so what already happened stays as it was;
     * - rows already on one of the new days stay put;
     * - the other movable rows take the free new days in date order;
     * - when there are more rows than days, empty rows go first; a filled row without a day keeps its date;
     * - new days left over get an empty row.
     * Moving a send row's date makes it a new invitation (see SendSpeakers).
     *
     * @param  'toSend'|'toReceive'  $relation
     * @param  (callable(Carbon): bool)|null  $isMovable  which rows may move (default: every future row)
     */
    public function realignDates(Schedule $schedule, string $relation, int $weekday, ?callable $isMovable = null): void
    {
        DB::transaction(function () use ($schedule, $relation, $weekday, $isMovable) {
            $month = Carbon::parse($schedule->month)->startOfMonth();
            $today = today();
            $targets = collect($month->daysUntil($month->copy()->endOfMonth()))
                ->filter(fn (Carbon $day) => $day->dayOfWeek === $weekday && $day->greaterThanOrEqualTo($today))
                ->map(fn (Carbon $day) => $day->toDateString())
                ->values();

            $rows = $schedule->{$relation}()->get()
                ->sortBy(fn (Model $row) => $row->getRawOriginal('date'))
                ->values();
            $rawDate = fn (Model $row): string => Carbon::parse($row->getRawOriginal('date'))->toDateString();
            $upcoming = $rows->filter(fn (Model $row) => $rawDate($row) >= $today->toDateString());

            $settled = $upcoming->filter(fn (Model $row) => $targets->contains($rawDate($row)));
            $freeTargets = $targets->diff($settled->map($rawDate))->values();
            $movable = $upcoming
                ->reject(fn (Model $row) => $targets->contains($rawDate($row)))
                ->filter(fn (Model $row) => ! $isMovable || $isMovable(Carbon::parse($rawDate($row))))
                ->values();

            $excess = $movable->count() - $freeTargets->count();
            if ($excess > 0) {
                $dropped = $movable->filter(fn (Model $row) => $this->isEmptyRow($row))->reverse()->take($excess);
                $dropped->each->delete();
                $movable = $movable->diff($dropped)->values();
            }

            $movable->each(function (Model $row, int $index) use ($freeTargets) {
                if (isset($freeTargets[$index])) {
                    $row->update(['date' => $freeTargets[$index]]);
                }
            });

            $freeTargets->slice($movable->count())
                ->each(fn (string $date) => $schedule->{$relation}()->create(['date' => $date]));
        });
    }

    private function isEmptyRow(Model $row): bool
    {
        return ! $row->speaker_id && ! $row->speech_id && ! ($row->getAttributes()['speaker'] ?? null);
    }

    /**
     * Save the weeks our speakers go to the other congregation.
     *
     * @param  array<int, array{id?: int|null, date: string, speech?: int|null, speaker?: int|null}>  $weeks
     */
    public function syncSendWeeks(Schedule $schedule, array $weeks): void
    {
        $this->syncWeeks($schedule, 'toSend', $weeks, fn (array $week): array => [
            'date' => dateConverter($week['date']),
            'speech_id' => $week['speech'] ?? null,
            'speaker_id' => $week['speaker'] ?? null,
        ]);
    }

    /**
     * Save the weeks visiting speakers come to our congregation.
     *
     * When one of our speakers gives the talk, the registered name replaces the typed one.
     *
     * @param  array<int, array{id?: int|null, date: string, speech?: int|null, speaker?: string|null, speaker_id?: int|null, is_guest?: bool, is_cancelled?: bool}>  $weeks
     */
    public function syncReceiveWeeks(Schedule $schedule, array $weeks): void
    {
        $ourSpeakerNames = Speaker::withTrashed()
            ->whereKey(array_filter(array_column($weeks, 'speaker_id')))
            ->pluck('name', 'id');

        $this->syncWeeks($schedule, 'toReceive', $weeks, fn (array $week): array => [
            'date' => dateConverter($week['date']),
            'speech_id' => $week['speech'] ?? null,
            'speaker_id' => $week['speaker_id'] ?? null,
            'speaker' => isset($week['speaker_id']) ? $ourSpeakerNames[$week['speaker_id']] : ($week['speaker'] ?? null),
            'is_guest' => (bool) ($week['is_guest'] ?? false),
            'is_cancelled' => (bool) ($week['is_cancelled'] ?? false),
        ]);
    }

    /**
     * Update the rows that kept their id, create the ones without id and delete only the rows left out,
     * all or nothing, so each row keeps its identity between saves.
     *
     * @param  'toSend'|'toReceive'  $relation
     * @param  array<int, array<string, mixed>>  $weeks
     * @param  callable(array<string, mixed>): array<string, mixed>  $attributesFor
     */
    private function syncWeeks(Schedule $schedule, string $relation, array $weeks, callable $attributesFor): void
    {
        DB::transaction(function () use ($schedule, $relation, $weeks, $attributesFor) {
            $existingRows = $schedule->{$relation}()->get()->keyBy('id');
            $keptIds = [];

            foreach ($weeks as $week) {
                $row = isset($week['id']) ? $existingRows->get($week['id']) : null;
                $row ??= $schedule->{$relation}()->make();

                $row->fill($attributesFor($week))->save();

                $keptIds[] = $row->id;
            }

            $schedule->{$relation}()->whereKeyNot($keptIds)->delete();
        });
    }

    /**
     * @return bool|null
     */
    public function delete(Schedule $schedule)
    {
        return $schedule->delete();
    }
}
