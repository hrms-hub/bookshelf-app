<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\StoreBookRequest as WebStoreBookRequest;

class StoreBookRequest extends WebStoreBookRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'user_id' => [
                'required',
                'integer',
                'exists:users,id',
            ],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'user_id.required' => '登録者IDは必須です。',
            'user_id.integer' => '登録者IDは整数で指定してください。',
            'user_id.exists' => '指定された登録者は存在しません。',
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
