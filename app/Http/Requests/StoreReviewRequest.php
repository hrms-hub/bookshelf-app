<?php

namespace App\Http\Requests;

use App\Models\Review;
use Illuminate\Foundation\Http\FormRequest;

class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Review::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'rating.required' => '評価は1～5の整数で選択してください。',
            'rating.integer' => '評価は1～5の整数で選択してください。',
            'rating.between' => '評価は1～5の整数で選択してください。',
            'comment.required' => 'レビューコメントは必須です。',
            'comment.string' => 'コメントは文字列で入力してください。',
            'comment.max' => 'コメントは1000文字以内で入力してください。',
        ];
    }

    public function attributes(): array
    {
        return [
            'rating' => '評価',
            'comment' => 'レビューコメント',
        ];
    }
}
