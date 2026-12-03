<?php

namespace App\Modules\Ai\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AiQueryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'min:2', 'max:1000'],
            'filters' => ['nullable', 'array'],
        ];
    }
}
