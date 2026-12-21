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

                if (! $schedule->save()) {
                    throw new Exception('Erro ao inserir no banco de dados');
                }

                $this->saveReceiveDates($schedule);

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
     * @param  array<int, array{id?: int|null, date: string, speech?: int|null, speaker?: string|null, speaker_id?: int|null, is_guest?: bool}>  $weeks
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
