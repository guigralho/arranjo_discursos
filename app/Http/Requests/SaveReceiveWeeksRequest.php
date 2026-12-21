<?php

namespace App\Http\Requests;

use App\Models\ReceiveSpeakers;
use App\Models\Speaker;
use App\Models\Speech;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        ];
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
        ];
    }
}
