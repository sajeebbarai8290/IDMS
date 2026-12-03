<?php

namespace App\Modules\Ai\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewAiReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:1500'],
            'reason' => ['nullable', 'string', 'max:1500'],
        ];
    }
}
