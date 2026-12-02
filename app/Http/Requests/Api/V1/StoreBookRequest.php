<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\StoreBookRequest as WebStoreBookRequest;

class StoreBookRequest extends WebStoreBookRequest
{
    public function authorize(): bool
    {
        return parent::authorize();
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'user_id' => ['missing'],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'user_id.missing' => '登録者IDは変更できません。',
        ]);
    }

    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            'user_id' => '登録者ID',
        ]);
    }
}
