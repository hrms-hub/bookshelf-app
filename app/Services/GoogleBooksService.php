<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleBooksService
{
    /**
     * ISBNを使用してGoogle Booksから書籍情報を取得する。
     *
     * @return array<string, mixed>|null
     */
    public function searchByIsbn(string $isbn): ?array
    {
        $key = config('services.google_books.key');

        if (empty($key)) {
            throw new RuntimeException('Google Books API is not configured.');
        }

        $response = Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(10)
            ->get('https://www.googleapis.com/books/v1/volumes', [
                'q' => 'isbn:'.$isbn,
                'key' => $key,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Google Books API request failed.');
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException('Invalid Google Books API response.');
        }

        $volume = data_get($payload, 'items.0.volumeInfo');

        if (! is_array($volume)) {
            return null;
        }

        $authors = data_get($volume, 'authors', []);

        return [
            'title' => mb_substr((string) ($volume['title'] ?? ''), 0, 255),
            'author' => mb_substr(implode('、', (array) $authors), 0, 255),
            'isbn' => $isbn,
            'published_date' => $this->normalizePublishedDate(
                $volume['publishedDate'] ?? null
            ),
            'description' => mb_substr(
                (string) ($volume['description'] ?? ''),
                0,
                2000
            ),
            'image_url' => data_get($volume, 'imageLinks.thumbnail', ''),
        ];
    }

    /**
     * 年月日が揃っている有効な日付だけを返す。
     */
    private function normalizePublishedDate(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $matches)) {
            return null;
        }

        if (! checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            return null;
        }

        return $value;
    }
}
