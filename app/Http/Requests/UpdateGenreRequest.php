<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class UpdateGenreRequest extends StoreGenreRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('genres', 'name')
                    ->ignore($this->route('genre')->id),
            ],
        ];
    }
}
