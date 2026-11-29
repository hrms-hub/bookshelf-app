<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;

class RegisterResponse implements RegisterResponseContract
{
    public function toResponse($request)
    {
        return redirect()
            ->to(config('fortify.home'))
            ->with('success', '会員登録が完了しました。');
    }
}
