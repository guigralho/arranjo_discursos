<?php

namespace App\Http\Requests;

use App\Models\Speaker;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScheduleOfferRequest extends FormRequest
{
    /**
     * The arrangement is resolved through the tenant-scoped route binding, so any user who reaches this request may use it.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The speakers offered, in the order they should appear; only our congregation's speakers
     * (validation skips the global scope, so the tenant filter is explicit).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array'],
            'ids.*' => [
                'integer',
                'distinct',
                Rule::exists(Speaker::class, 'id')->where('congregation_id', $this->user()->congregation_id),
            ],
        ];
    }

    /**
     * @return list<int>
     */
    public function speakerIds(): array
    {
        return array_map('intval', $this->validated('ids'));
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ids' => 'oradores',
            'ids.*' => 'orador',
        ];
    }
}
