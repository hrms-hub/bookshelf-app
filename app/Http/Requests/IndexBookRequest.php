<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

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
            'sort' => ['nullable', 'in:latest,oldest,title,rating'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'keyword.string' => '検索キーワードは文字列で入力してください。',
            'keyword.max' => '検索キーワードは100文字以内で入力してください。',
            'genre.integer' => 'ジャンルの指定が正しくありません。',
            'genre.exists' => 'ジャンルの指定が正しくありません。',
            'sort.in' => '並び順の指定が正しくありません。',
            'page.integer' => 'ページ番号を正しく指定してください。',
            'page.min' => 'ページ番号を正しく指定してください。',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }

        throw new HttpResponseException(
            redirect()
                ->route('books.index')
                ->withErrors($validator)
                ->with('error', $validator->errors()->first())
        );
    }
}
