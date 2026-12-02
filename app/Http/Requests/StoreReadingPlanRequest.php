<?php

namespace App\Http\Requests;

use App\Models\ReadingPlan;
use Illuminate\Foundation\Http\FormRequest;

class StoreReadingPlanRequest extends FormRequest
{
    protected $redirectRoute = 'reading-plans.create';

    public function authorize(): bool
    {
        return $this->user()?->can('create', ReadingPlan::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'book_id' => ['required', 'integer', 'exists:books,id'],
            'target_date' => ['required', 'date', 'after_or_equal:today'],
            'user_id' => ['missing'],
            'status' => ['missing'],
            'completed_at' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'book_id.required' => '書籍を選択してください。',
            'book_id.integer' => '書籍の指定が正しくありません。',
            'book_id.exists' => '指定された書籍が存在しません。',
            'target_date.required' => '期日を入力してください。',
            'target_date.date' => '期日を正しい日付で入力してください。',
            'target_date.after_or_equal' => '期日は今日以降の日付を指定してください。',
            'user_id.missing' => 'ユーザーIDは指定できません。',
            'status.missing' => '状態は指定できません。',
            'completed_at.missing' => '完了日時は指定できません。',
        ];
    }
}
