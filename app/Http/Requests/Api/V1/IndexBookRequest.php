<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class IndexBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'keyword' => ['nullable', 'string', 'max:100'],
            'genre' => ['nullable', 'integer', 'exists:genres,id'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function messages(): array
    {
        return [
            'keyword.string' => '検索キーワードは文字列で入力してください。',
            'keyword.max' => '検索キーワードは100文字以内で入力してください。',
            'genre.integer' => 'ジャンルの指定が正しくありません。',
            'genre.exists' => 'ジャンルの指定が正しくありません。',
            'page.integer' => 'ページ番号・件数は有効な整数で指定してください。',
            'page.min' => 'ページ番号・件数は有効な整数で指定してください。',
            'per_page.integer' => 'ページ番号・件数は有効な整数で指定してください。',
            'per_page.between' => 'ページ番号・件数は有効な整数で指定してください。',
        ];
    }

    public function attributes(): array
    {
        return [
            'keyword' => '検索キーワード',
            'genre' => 'ジャンル',
            'page' => 'ページ番号',
            'per_page' => 'ページあたりの件数',
        ];
    }
}
