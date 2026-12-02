<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IndexReadingPlanRequest extends FormRequest
{
    protected $redirectRoute = 'reading-plans.index';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', 'in:all,in_progress,completed,expired'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.in' => '状態の指定が正しくありません。',
        ];
    }
}
