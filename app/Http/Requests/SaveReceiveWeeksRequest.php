<?php

namespace App\Http\Requests;

use App\Models\ReceiveSpeakers;
use App\Models\Schedule;
use App\Models\Speaker;
use App\Models\Speech;
use App\Services\SpeechAvailabilityService;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveReceiveWeeksRequest extends FormRequest
{
    /**
     * The arrangement is resolved through the tenant-scoped route binding, so any user who reaches this request may edit it.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Visiting speakers are typed as free text because they belong to another congregation;
     * when one of our own speakers gives the talk, speaker_id points to that speaker (tenant filtered here,
     * since validation skips the global scope).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'weeks' => ['required', 'array'],
            'weeks.*.id' => [
                'nullable',
                'integer',
                'distinct',
                Rule::exists(ReceiveSpeakers::class, 'id')->where('schedule_id', $this->route('schedule')->id),
            ],
            'weeks.*.date' => ['required', 'date_format:d/m/Y'],
            'weeks.*.speech' => ['nullable', 'integer', Rule::exists(Speech::class, 'id')],
            'weeks.*.speaker' => ['nullable', 'string', 'max:255'],
            'weeks.*.speaker_id' => [
                'nullable',
                'integer',
                Rule::exists(Speaker::class, 'id')->where('congregation_id', $this->user()->congregation_id),
            ],
            'weeks.*.is_guest' => ['boolean'],
            'weeks.*.is_cancelled' => ['boolean'],
            'weeks.*.repeat_confirmed' => ['boolean'],
        ];
    }

    /**
     * A theme given here less than two years before or after a week needs "Repetir mesmo assim".
     * Only rows whose theme is new or changed are checked, so saving an old arrangement again never asks twice.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(SpeechAvailabilityService $speechAvailability): array
    {
        return [
            function (Validator $validator) use ($speechAvailability): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Schedule $schedule */
                $schedule = $this->route('schedule');
                $weeks = $this->input('weeks', []);
                $savedSpeeches = ReceiveSpeakers::query()
                    ->where('schedule_id', $schedule->id)
                    ->pluck('speech_id', 'id');

                foreach ($weeks as $index => $week) {
                    $speechId = (int) ($week['speech'] ?? 0);
                    $isUnchanged = ! empty($week['id']) && (int) $savedSpeeches->get($week['id']) === $speechId;
                    if (! $speechId || $isUnchanged || filter_var($week['repeat_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                        continue;
                    }

                    $message = $this->clashInThisArrangement($weeks, $index, $speechId)
                        ?? $this->clashElsewhere($speechAvailability, $schedule, $speechId, $week['date']);

                    if ($message) {
                        $validator->errors()->add("weeks.{$index}.speech", $message.' Marque “Repetir mesmo assim” para manter.');
                    }
                }
            },
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $weeks
     */
    private function clashInThisArrangement(array $weeks, int $index, int $speechId): ?string
    {
        foreach ($weeks as $otherIndex => $other) {
            if ($otherIndex < $index && (int) ($other['speech'] ?? 0) === $speechId) {
                return 'Este tema também está em '.Carbon::createFromFormat('d/m/Y', $other['date'])->format('d/m').' neste arranjo.';
            }
        }

        return null;
    }

    private function clashElsewhere(SpeechAvailabilityService $speechAvailability, Schedule $schedule, int $speechId, string $date): ?string
    {
        $weekDate = Carbon::createFromFormat('d/m/Y', $date)->startOfDay();
        $clash = $speechAvailability->conflictFor($schedule, $speechId, $weekDate);

        if (! $clash) {
            return null;
        }

        return $clash->lessThanOrEqualTo(today())
            ? 'Este tema foi feito aqui em '.$clash->format('d/m/Y').'.'
            : 'Este tema já está agendado para '.$clash->format('d/m/Y').'.';
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'weeks' => 'semanas',
            'weeks.*.date' => 'data',
            'weeks.*.speech' => 'tema',
            'weeks.*.speaker' => 'orador',
            'weeks.*.speaker_id' => 'orador',
            'weeks.*.is_guest' => 'convite',
            'weeks.*.is_cancelled' => 'visita não realizada',
            'weeks.*.repeat_confirmed' => 'repetir mesmo assim',
        ];
    }
}
