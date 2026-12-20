<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScheduleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The meeting day is required because it generates the dates we send speakers on.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'formatted_month' => ['required', 'date_format:m/Y'],
            'congregation' => ['required', 'max:255'],
            'day' => ['required', Rule::in(['Sábado', 'Domingo'])],
            'hour' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'contact' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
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
            'formatted_month' => 'mês',
            'congregation' => 'congregação',
            'day' => 'dia da reunião',
            'hour' => 'horário',
            'contact' => 'responsável',
        ];
    }
}
