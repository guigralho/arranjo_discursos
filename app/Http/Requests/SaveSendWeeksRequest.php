<?php

namespace App\Http\Requests;

use App\Models\SendSpeakers;
use App\Models\Speaker;
use App\Models\Speech;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSendWeeksRequest extends FormRequest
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
     * Validation rules query the database directly and skip the congregation global scope,
     * so the speaker and row rules carry the tenant filter themselves.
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
                Rule::exists(SendSpeakers::class, 'id')->where('schedule_id', $this->route('schedule')->id),
            ],
            'weeks.*.date' => ['required', 'date_format:d/m/Y'],
            'weeks.*.speech' => ['nullable', 'integer', Rule::exists(Speech::class, 'id')],
            'weeks.*.speaker' => [
                'nullable',
                'integer',
                Rule::exists(Speaker::class, 'id')->where('congregation_id', $this->user()->congregation_id),
            ],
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
        ];
    }
}
