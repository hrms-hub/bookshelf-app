<?php

namespace Tests\Feature;

use App\Models\User;
use Laravel\Sanctum\Sanctum;

class BasicApiTest extends BasicFeatureTestCase
{
    // B-042: 公開書籍一覧API
    public function test_b042_public_book_index(): void
    {
        $user = User::factory()->create();
        $genre = $this->makeGenre();

        for ($i = 0; $i < 21; $i++) {
            $this->makeBook($user, $genre);
        }

        $this->getJson('/api/v1/books')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 21)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'title',
                        'author',
                        'isbn',
                        'published_date',
                        'description',
                        'image_url',
                        'genres',
                        'average_rating',
                        'reviews_count',
                    ],
                ],
                'links',
                'meta',
            ]);
    }

    // B-043: API検索・絞り込み・ページネーション
    public function test_b043_api_filters_and_pagination(): void
    {
        $genre = $this->makeGenre();

        $first = $this->makeBook(null, $genre, [
            'title' => '吾輩は猫である',
        ]);

        $second = $this->makeBook(null, $genre, [
            'author' => '吾輩テスト著者',
        ]);

        $this->makeBook(null, null, [
            'title' => '吾輩の別ジャンル',
        ]);

        $this->makeBook(null, $genre, [
            'title' => '無関係の書籍',
        ]);

        $query = http_build_query([
            'keyword' => '吾輩',
            'genre' => $genre->id,
            'per_page' => 1,
            'page' => 1,
        ]);

        $this->getJson('/api/v1/books?'.$query)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 1);

        $query = http_build_query([
            'keyword' => '吾輩',
            'genre' => $genre->id,
            'per_page' => 1,
            'page' => 2,
        ]);

        $this->getJson('/api/v1/books?'.$query)
            ->assertOk()
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('meta.current_page', 2);
    }

    // B-044: API検索条件のバリデーション
    public function test_b044_invalid_api_query_is_rejected(): void
    {
        foreach ([
            'genre' => [99999999, 'invalid'],
            'page' => [0, -1, 'invalid'],
            'per_page' => [0, 101, 'invalid'],
            'keyword' => [str_repeat('a', 101)],
        ] as $field => $values) {
            foreach ($values as $value) {
                $query = http_build_query([$field => $value]);

                $this->getJson('/api/v1/books?'.$query)
                    ->assertUnprocessable()
                    ->assertJsonPath(
                        'message',
                        '入力内容を確認してください。'
                    )
                    ->assertJsonValidationErrors([$field]);
            }
        }
    }

    // B-045: 書籍詳細API
    public function test_b045_public_book_detail(): void
    {
        $genre = $this->makeGenre();
        $book = $this->makeBook(null, $genre);

        $review = $this->makeReview($book, null, 4);
        $this->makeReview($book, null, 5);

        $response = $this->getJson("/api/v1/books/{$book->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonPath('data.title', $book->title)
            ->assertJsonPath('data.genres.0.id', $genre->id)
            ->assertJsonPath('data.average_rating', 4.5)
            ->assertJsonPath('data.reviews_count', 2)
            ->assertJsonCount(2, 'data.reviews')
            ->assertJsonFragment([
                'user_name' => $review->user->name,
                'comment' => $review->comment,
            ])
            ->assertJsonStructure([
                'data' => [
                    'reviews' => [
                        '*' => [
                            'id',
                            'user_name',
                            'rating',
                            'comment',
                            'created_at',
                        ],
                    ],
                ],
            ]);

        $unrated = $this->makeBook();

        $this->getJson("/api/v1/books/{$unrated->id}")
            ->assertOk()
            ->assertJsonPath('data.average_rating', null)
            ->assertJsonPath('data.reviews_count', 0)
            ->assertJsonCount(0, 'data.reviews');
    }

    // B-046: 存在しない書籍のAPI操作
    public function test_b046_missing_book_returns_json_404(): void
    {
        $url = '/api/v1/books/99999999';

        Sanctum::actingAs(User::factory()->create());

        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $this->json($method, $url)
                ->assertNotFound()
                ->assertExactJson([
                    'message' => '指定された書籍が見つかりません。',
                ]);
        }
    }

    // B-047: 認証済み書籍登録API
    public function test_b047_authenticated_api_can_create_book(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $data = $this->bookPayload();

        $response = $this->postJson('/api/v1/books', $data)
            ->assertCreated()
            ->assertJsonPath('data.title', $data['title'])
            ->assertJsonPath('data.isbn', $data['isbn'])
            ->assertJsonPath('data.average_rating', null)
            ->assertJsonPath('data.reviews_count', 0)
            ->assertJsonPath(
                'data.genres.0.id',
                $data['genres'][0]
            );

        $bookId = $response->json('data.id');

        $this->assertDatabaseHas('books', [
            'id' => $bookId,
            'user_id' => $user->id,
            'isbn' => $data['isbn'],
        ]);

        $this->assertDatabaseHas('book_genre', [
            'book_id' => $bookId,
            'genre_id' => $data['genres'][0],
        ]);

    }

    // B-048: 書籍登録APIの入力エラー
    public function test_b048_invalid_api_book_is_rejected(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $data = $this->bookPayload();

        foreach ([
            'user_id' => [99999999, null, $user->id],
            'isbn' => ['123456789012', '123456789012A'],
            'title' => [''],
            'author' => [''],
            'published_date' => ['2025-02-30'],
            'genres' => [[]],
        ] as $field => $values) {
            foreach ($values as $value) {
                $this->postJson('/api/v1/books', array_merge(
                    $data,
                    [$field => $value]
                ))
                    ->assertUnprocessable()
                    ->assertJsonPath(
                        'message',
                        '入力内容を確認してください。'
                    )
                    ->assertJsonValidationErrors([$field]);
            }
        }

        $this->assertDatabaseCount('books', 0);

        $book = $this->makeBook();

        $this->postJson('/api/v1/books', array_merge(
            $data,
            ['isbn' => $book->isbn]
        ))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'isbn' => 'このISBNは既に登録されています。',
            ]);

        $this->assertDatabaseCount('books', 1);
    }

    // B-049: 認証済み書籍更新API
    public function test_b049_authenticated_api_can_update_book(): void
    {
        $book = $this->makeBook();
        Sanctum::actingAs($book->user);
        $data = $this->bookPayload();

        $data['isbn'] = $book->isbn;

        $this->putJson("/api/v1/books/{$book->id}", $data)
            ->assertOk()
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonPath('data.title', $data['title'])
            ->assertJsonPath('data.isbn', $data['isbn'])
            ->assertJsonPath(
                'data.genres.0.id',
                $data['genres'][0]
            );

        $updated = $book->fresh();

        $this->assertSame($data['title'], $updated->title);
        $this->assertSame($book->user_id, $updated->user_id);

        $this->assertSame(
            $data['genres'],
            $updated->genres()->pluck('genres.id')->all()
        );
    }

    // B-050: APIから登録者IDを変更できない
    public function test_b050_api_cannot_change_book_owner(): void
    {
        $book = $this->makeBook();
        Sanctum::actingAs($book->user);
        $other = User::factory()->create();

        $data = $this->bookPayload();
        $data['isbn'] = $book->isbn;
        $data['user_id'] = $other->id;

        $this->putJson("/api/v1/books/{$book->id}", $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'user_id' => '登録者IDは変更できません。',
            ]);

        $updated = $book->fresh();

        $this->assertSame($book->user_id, $updated->user_id);
        $this->assertSame($book->title, $updated->title);
    }

    // B-051: 認証済み書籍削除API
    public function test_b051_authenticated_api_can_delete_book(): void
    {
        $book = $this->makeBook();
        Sanctum::actingAs($book->user);
        $genre = $book->genres()->firstOrFail();
        $review = $this->makeReview($book);

        $user = User::factory()->create();

        $user->favoriteBooks()->attach($book->id);
        $user->likedReviews()->attach($review->id);

        $this->deleteJson("/api/v1/books/{$book->id}")
            ->assertNoContent();

        $this->assertBookRelationsDeleted($book, $review);
        $this->assertModelExists($genre);
    }

    // B-052: 検索条件をページネーションに引き継ぐ
    public function test_b052_api_pagination_preserves_filters(): void
    {
        $this->makeBook(null, null, [
            'title' => '吾輩は猫である',
        ]);

        $query = http_build_query([
            'keyword' => '吾輩',
            'per_page' => 20,
            'page' => 1,
        ]);

        $response = $this->getJson('/api/v1/books?'.$query)
            ->assertOk();

        foreach (['first', 'last'] as $link) {
            $url = $response->json("links.{$link}");

            $this->assertNotNull($url);

            parse_str(
                parse_url($url, PHP_URL_QUERY) ?? '',
                $parameters
            );

            $this->assertSame('吾輩', $parameters['keyword']);
            $this->assertSame('20', $parameters['per_page']);
        }
    }
}
