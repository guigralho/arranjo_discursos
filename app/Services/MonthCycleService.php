<?php

namespace App\Services;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\SendSpeakers;
use App\Models\Speaker;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where next month's cycle stands, for the dashboard: the steps from creating the arrangement to every
 * date being filled in, invitations waiting too long and speakers whose details are missing.
 */
class MonthCycleService
{
    /**
     * Days after which an unanswered invitation needs a nudge.
     */
    public const WAITING_DAYS = 3;

    /**
     * @return array{
     *     month: string,
     *     schedule: array{id: int, congregation: string}|null,
     *     steps: list<array{key: string, label: string, done: bool, detail: string|null}>,
     *     waiting: list<array{id: int, schedule_id: int, speaker: string, date: string, invited_at: string}>,
     *     incomplete_speakers: list<array{id: int, name: string, missing: list<string>}>
     * }
     */
    public function summary(?Schedule $next): array
    {
        $month = today()->startOfMonth()->addMonth();

        return [
            'month' => $month->format('m/Y'),
            'schedule' => $next ? ['id' => $next->id, 'congregation' => $next->congregation] : null,
            'steps' => $this->steps($next),
            'waiting' => $this->waiting(),
            'incomplete_speakers' => $this->incompleteSpeakers(),
        ];
    }

    /**
     * @return list<array{key: string, label: string, done: bool, detail: string|null}>
     */
    private function steps(?Schedule $next): array
    {
        // A send row left empty means none of our speakers goes that weekend, so only filled rows count.
        $send = ($next ? $next->toSend()->get() : collect())
            ->filter(fn (SendSpeakers $row) => $row->speaker_id || $row->speech_id);
        $placed = $send->filter(fn (SendSpeakers $row) => $row->speaker_id && $row->status !== SendSpeakers::STATUS_DECLINED);
        $receive = $next ? $next->toReceive()->get() : collect();
        $receiveFilled = $receive->filter(
            fn (ReceiveSpeakers $row) => $row->is_cancelled || (($row->getAttributes()['speaker'] ?? null) && $row->speech_id)
        );
        $withTheme = $placed->filter(fn (SendSpeakers $row) => $row->speech_id);
        $invited = $placed->filter(fn (SendSpeakers $row) => $row->status !== SendSpeakers::STATUS_PENDING);
        $confirmed = $placed->filter(fn (SendSpeakers $row) => $row->status === SendSpeakers::STATUS_CONFIRMED);
        $hasSend = $send->isNotEmpty();
        $counted = fn (int $done, int $total): ?string => $total > 0 ? "{$done} de {$total}" : null;

        return [
            ['key' => 'created', 'label' => 'Arranjo criado', 'done' => $next !== null, 'detail' => $next?->congregation],
            [
                'key' => 'offer',
                'label' => 'Pedido enviado ao parceiro',
                'done' => $next?->offer_sent_at !== null,
                'detail' => $next?->offer_sent_at?->format('d/m'),
            ],
            [
                'key' => 'themes',
                'label' => 'Oradores e temas definidos',
                'done' => $hasSend && $withTheme->count() === $send->count(),
                'detail' => $counted($withTheme->count(), $send->count()),
            ],
            [
                'key' => 'invited',
                'label' => 'Convites enviados',
                'done' => $hasSend && $placed->isNotEmpty() && $invited->count() === $send->count(),
                'detail' => $counted($invited->count(), $send->count()),
            ],
            [
                'key' => 'confirmed',
                'label' => 'Oradores confirmados',
                'done' => $hasSend && $confirmed->count() === $send->count(),
                'detail' => $counted($confirmed->count(), $send->count()),
            ],
            [
                'key' => 'receive',
                'label' => 'Recebimento preenchido',
                'done' => $receive->isNotEmpty() && $receiveFilled->count() === $receive->count(),
                'detail' => $counted($receiveFilled->count(), $receive->count()),
            ],
        ];
    }

    /**
     * Invitations sent more than WAITING_DAYS ago, for dates still ahead, with no answer.
     *
     * @return list<array{id: int, schedule_id: int, speaker: string, date: string, invited_at: string}>
     */
    private function waiting(): array
    {
        return SendSpeakers::query()
            ->with('speaker')
            ->whereHas('schedule')
            ->where('status', SendSpeakers::STATUS_INVITED)
            ->where('invited_at', '<=', now()->subDays(self::WAITING_DAYS))
            ->whereDate('date', '>=', today())
            ->orderBy('date')
            ->get()
            ->filter(fn (SendSpeakers $row) => $row->speaker !== null)
            ->map(fn (SendSpeakers $row): array => [
                'id' => $row->id,
                'schedule_id' => $row->schedule_id,
                'speaker' => $row->speaker->name,
                'date' => $row->date,
                'invited_at' => $row->invited_at->format('d/m'),
            ])
            ->values()
            ->all();
    }

    /**
     * Speakers in the rotation who cannot be invited properly: no phone for WhatsApp or no prepared theme.
     *
     * @return list<array{id: int, name: string, missing: list<string>}>
     */
    private function incompleteSpeakers(): array
    {
        $today = Carbon::today()->toDateString();

        return Speaker::query()
            ->where(fn (Builder $query) => $query->whereNull('paused_until')->orWhere('paused_until', '<', $today))
            ->where(fn (Builder $query) => $query->whereNull('phone')->orWhere('phone', '')->orWhereDoesntHave('speeches'))
            ->withCount('speeches')
            ->orderBy('name')
            ->get()
            ->map(fn (Speaker $speaker): array => [
                'id' => $speaker->id,
                'name' => $speaker->name,
                'missing' => array_values(array_filter([
                    blank($speaker->phone) ? 'telefone' : null,
                    $speaker->speeches_count === 0 ? 'temas' : null,
                ])),
            ])
            ->all();
    }
}
