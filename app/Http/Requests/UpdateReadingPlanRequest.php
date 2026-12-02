<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateReadingPlanRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('plan'));
    }

    public function rules(): array
    {
        return [
            'target_date' => ['required', 'date', 'after_or_equal:today'],
            'book_id' => ['missing'],
            'user_id' => ['missing'],
            'status' => ['missing'],
            'completed_at' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'target_date.required' => '期日を入力してください。',
            'target_date.date' => '期日を正しい日付で入力してください。',
            'target_date.after_or_equal' => '期日は今日以降の日付を指定してください。',
            'book_id.missing' => '書籍は変更できません。',
            'user_id.missing' => 'ユーザーIDは変更できません。',
            'status.missing' => '状態は変更できません。',
            'completed_at.missing' => '完了日時は変更できません。',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('reading-plans.edit', $this->route('plan'));
    }
}
