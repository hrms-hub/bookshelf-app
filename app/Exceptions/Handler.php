<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    /**
     * @param  Request  $request
     */
    public function render($request, Throwable $e): Response
    {
        if (! $request->is('api/v1/books', 'api/v1/books/*')) {
            return parent::render($request, $e);
        }

        if ($e instanceof AuthenticationException) {
            return response()->json([
                'message' => '認証が必要です。',
            ], 401);
        }

        if ($e instanceof ValidationException) {
            return response()->json([
                'message' => '入力内容を確認してください。',
                'errors' => $e->errors(),
            ], 422);
        }

        if (
            $e instanceof ModelNotFoundException
            || $e instanceof NotFoundHttpException
        ) {
            return response()->json([
                'message' => '指定された書籍が見つかりません。',
            ], 404);
        }

        $request->headers->set('Accept', 'application/json');

        $response = parent::render($request, $e);

        if ($response->getStatusCode() === 403) {
            return response()->json([
                'message' => 'この操作を行う権限がありません。',
            ], 403);
        }

        if ($response->getStatusCode() >= 500) {
            return response()->json([
                'message' => 'サーバー内部でエラーが発生しました。',
            ], 500);
        }

        return $response;
    }
}
