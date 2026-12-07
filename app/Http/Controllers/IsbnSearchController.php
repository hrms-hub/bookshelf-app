<?php

namespace App\Http\Controllers;

use App\Http\Requests\IsbnSearchRequest;
use App\Services\GoogleBooksService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class IsbnSearchController extends Controller
{
    /**
     * ISBN検索結果をJSON形式で返す。
     */
    public function __invoke(
        IsbnSearchRequest $request,
        GoogleBooksService $service
    ): JsonResponse {
        $isbn = $request->validated('isbn');

        try {
            $book = $service->searchByIsbn($isbn);
        } catch (ConnectionException|RuntimeException $e) {
            return response()->json([
                'error' => '外部サービスとの通信に失敗しました。時間をおいて再度お試しください。',
            ], 502);
        }

        if ($book === null) {
            return response()->json([
                'error' => '書籍情報を取得できませんでした。ISBNをご確認ください。',
            ], 404);
        }

        return response()->json($book);
    }
}
