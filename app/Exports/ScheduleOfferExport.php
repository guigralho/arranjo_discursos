<?php

namespace App\Exports;

use App\Models\Speaker;
use App\Models\Speech;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * The spreadsheet sent to the partner congregation with the monthly offer.
 */
class ScheduleOfferExport implements WithMultipleSheets
{
    /**
     * @param  array{speakers: Collection<int, Speaker>, ourDates: list<array{date: string, weekday: string}>, recentSpeeches: Collection<int, array{number: int, theme: string, last_date: string}>}  $offer
     */
    public function __construct(public readonly array $offer) {}

    /**
     * @return list<ScheduleOfferSheet>
     */
    public function sheets(): array
    {
        return [
            new ScheduleOfferSheet('Nossos oradores', ['Orador', 'Nº', 'Tema preparado'], $this->speakerRows()),
            new ScheduleOfferSheet(
                'Nossas datas',
                ['Data', 'Dia', 'Seu orador', 'Nº do tema'],
                array_map(fn (array $day): array => [$day['date'], $day['weekday'], null, null], $this->offer['ourDates']),
            ),
            new ScheduleOfferSheet(
                'Temas feitos aqui',
                ['Nº', 'Tema', 'Última vez'],
                $this->offer['recentSpeeches']->map(fn (array $speech): array => [$speech['number'], $speech['theme'], $speech['last_date']])->all(),
            ),
        ];
    }

    /**
     * One row per prepared theme; the name only on the speaker's first row.
     *
     * @return list<list<string|int|null>>
     */
    private function speakerRows(): array
    {
        return $this->offer['speakers']->flatMap(function (Speaker $speaker): array {
            if ($speaker->speeches->isEmpty()) {
                return [[$speaker->name, null, 'Nenhum tema cadastrado']];
            }

            return $speaker->speeches->values()->map(fn (Speech $speech, int $index): array => [
                $index === 0 ? $speaker->name : null,
                $speech->number,
                $speech->theme,
            ])->all();
        })->values()->all();
    }
}
