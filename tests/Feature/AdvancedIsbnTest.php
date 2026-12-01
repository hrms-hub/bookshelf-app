<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class AdvancedIsbnTest extends BasicFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google_books.key' => 'test-api-key',
        ]);

        $this->actingAs(User::factory()->create());

        Http::preventStrayRequests();
    }

    private function googleResponse(?string $date = '2020-04-15'): array
    {
        return [
            'totalItems' => 1,
            'items' => [
                [
                    'volumeInfo' => [
                        'title' => 'テスト書籍',
                        'authors' => ['著者A', '著者B'],
                        'publishedDate' => $date,
                        'description' => 'テスト書籍の説明',
                        'imageLinks' => [
                            'thumbnail' => 'https://example.com/book.jpg',
                        ],
                    ],
                ],
            ],
        ];
    }

    // A-009：Google Books APIから正常取得
    public function test_a009_isbn_search_success(): void
    {
        Http::fake([
            'https://www.googleapis.com/books/v1/volumes*' => Http::response($this->googleResponse(), 200),
        ]);

        $this->getJson('/books/isbn/9784101010014')
            ->assertOk()
            ->assertJson([
                'title' => 'テスト書籍',
                'author' => '著者A、著者B',
                'isbn' => '9784101010014',
                'published_date' => '2020-04-15',
                'description' => 'テスト書籍の説明',
                'image_url' => 'https://example.com/book.jpg',
            ]);

        Http::assertSent(function ($request): bool {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

            return $request->method() === 'GET'
                && ($query['q'] ?? null) === 'isbn:9784101010014'
                && ($query['key'] ?? null) === 'test-api-key';
        });
    }

    // A-010：書籍未検出
    public function test_a010_book_not_found(): void
    {
        Http::fake([
            '*' => Http::response([
                'totalItems' => 0,
            ], 200),
        ]);

        $this->getJson('/books/isbn/9784101010014')
            ->assertNotFound()
            ->assertJson([
                'error' => '書籍情報を取得できませんでした。ISBNをご確認ください。',
            ]);
    }

    // A-011：ISBN形式不正
    public function test_a011_invalid_isbn(): void
    {
        Http::fake();

        foreach ([
            '123456789012',
            '12345678901234',
            '978410101001X',
        ] as $isbn) {
            $this->getJson('/books/isbn/'.$isbn)
                ->assertUnprocessable()
                ->assertJson([
                    'error' => 'ISBNは13桁の数字で入力してください。',
                ]);
        }

        Http::assertNothingSent();
    }

    // A-012：外部API通信障害
    public function test_a012_external_api_failure(): void
    {
        $attempt = 0;

        Http::fake(function () use (&$attempt) {
            $attempt++;

            return match ($attempt) {
                1 => Http::response([], 403),
                2 => Http::response([], 500),
                default => throw new ConnectionException('Timeout'),
            };
        });

        for ($i = 0; $i < 3; $i++) {
            $this->getJson('/books/isbn/9784101010014')
                ->assertStatus(502)
                ->assertJson([
                    'error' => '外部サービスとの通信に失敗しました。時間をおいて再度お試しください。',
                ]);
        }
    }

    // A-013：出版日の年月日形式を検証
    public function test_a013_published_date_normalization(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push($this->googleResponse('2020'))
                ->push($this->googleResponse('2020-04'))
                ->push($this->googleResponse('2020-04-15'))
                ->push($this->googleResponse(null))
                ->push($this->googleResponse('2025-02-30')),
        ]);

        foreach ([null, null, '2020-04-15', null, null] as $expected) {
            $this->getJson('/books/isbn/9784101010014')
                ->assertOk()
                ->assertJsonPath('published_date', $expected);
        }
    }
}
