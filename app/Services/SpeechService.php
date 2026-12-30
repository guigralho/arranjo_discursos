<?php

namespace App\Services;

use App\Models\Speech;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SpeechService
{
    public function __construct(
        public Speech $speech,
    ) {}

    public function findSpeechById($userId)
    {
        return $this->query()->find($userId);
    }

    /**
     * @return Builder
     */
    private function query()
    {
        return $this->speech->query();
    }

    /**
     * @return Builder
     */
    public function list(array $search = [])
    {
        $searchString = data_get($search, 'searchString', false);
        $hasSpeakers = data_get($search, 'hasSpeakers', false);
        $moreThan2Years = data_get($search, 'moreThan2Years', false);
        $query = $this->query();

        if ($searchString) {
            $query = $query->where(function ($query) use ($searchString) {
                return $query->where('number', $searchString)
                    ->orWhere('theme', 'like', "%{$searchString}%");
            });
        }

        if ($hasSpeakers == 'true') {
            $query = $query->has('speakers');
        }

        if ($moreThan2Years == 'true') {
            $query = app(SpeechAvailabilityService::class)
                ->availableSince($query, today()->subYears(SpeechAvailabilityService::REPEAT_WINDOW_YEARS));
        }

        return $query;
    }

    /**
     * @return array
     */
    public function update(Speech $speech)
    {
        return $this->create($speech);
    }

    /**
     * @return array
     */
    public function create(Speech $speech)
    {
        try {
            DB::transaction(function () use ($speech) {
                if (! $speech->save()) {
                    throw new Exception('Erro ao inserir no banco de dados');
                }

                return true;
            });

        } catch (Exception $exception) {
            $errors = json_decode($exception->getMessage(), true);
            if (isset($errors['errors'])) {
                return ['success' => false, 'message' => $errors['errors']];
            } else {
                return ['success' => false, 'message' => $exception->getMessage()];
            }
        }

        return ['success' => true, 'message' => 'Registro salvo com sucesso'];
    }

    /**
     * @return bool|null
     */
    public function delete(Speech $speech)
    {
        return $speech->delete();
    }
}
