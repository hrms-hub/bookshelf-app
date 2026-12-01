<?php

namespace App\Http\Controllers;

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
        string $isbn,
        GoogleBooksService $service
    ): JsonResponse {
        if (! preg_match('/\A[0-9]{13}\z/', $isbn)) {
            return response()->json([
                'error' => 'ISBNは13桁の数字で入力してください。',
            ], 422);
        }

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
