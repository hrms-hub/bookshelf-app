<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;

class BasicWebTest extends BasicFeatureTestCase
{
    // B-006: ゲストの書籍一覧
    public function test_b006_guest_can_view_books(): void
    {
        $user = User::factory()->create();
        $genre = $this->makeGenre();

        for ($i = 0; $i < 11; $i++) {
            $this->makeBook($user, $genre);
        }

        foreach (['/', '/books'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee($genre->name)
                ->assertViewHas('books', fn ($books) => $books->count() === 10
                    && $books->perPage() === 10
                    && $books->total() === 11
                );
        }
    }

    // B-007: ゲストの書籍詳細・ランキング
    public function test_b007_guest_can_view_detail_and_ranking(): void
    {
        $book = $this->makeBook();
        $review = $this->makeReview($book);

        $this->get("/books/{$book->id}")
            ->assertOk()
            ->assertSee($book->title)
            ->assertSee($review->comment);

        $this->get('/ranking')
            ->assertOk()
            ->assertSee($book->title);
    }

    // B-008: ゲストの保護画面・操作
    public function test_b008_guest_must_login(): void
    {
        $book = $this->makeBook();
        $review = $this->makeReview($book);
        $genre = $book->genres()->firstOrFail();

        foreach ([
            '/books/create',
            "/books/{$book->id}/edit",
            '/favorites',
            '/genres',
            '/genres/create',
            "/genres/{$genre->id}",
            "/genres/{$genre->id}/edit",
            "/reviews/{$review->id}/edit",
        ] as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        foreach ([
            ['POST', '/books'],
            ['PUT', "/books/{$book->id}"],
            ['DELETE', "/books/{$book->id}"],
            ['POST', "/books/{$book->id}/reviews"],
            ['PUT', "/reviews/{$review->id}"],
            ['DELETE', "/reviews/{$review->id}"],
            ['POST', "/reviews/{$review->id}/like"],
            ['POST', "/books/{$book->id}/favorites"],
            ['POST', '/genres'],
            ['PUT', "/genres/{$genre->id}"],
            ['DELETE', "/genres/{$genre->id}"],
        ] as [$method, $url]) {
            $this->call($method, $url)->assertRedirect('/login');
        }
    }

    // B-009: 存在しないデータ
    public function test_b009_missing_records_return_404(): void
    {
        $this->actingAs(User::factory()->create());

        foreach ([
            '/books/99999999',
            '/books/99999999/edit',
            '/reviews/99999999/edit',
            '/genres/99999999',
            '/genres/99999999/edit',
        ] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    // B-010: 書籍登録
    public function test_b010_user_can_create_book(): void
    {
        $user = User::factory()->create();
        $data = $this->bookPayload();

        $response = $this->actingAs($user)
            ->post('/books', $data)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '書籍を登録しました。');

        $book = Book::where('isbn', $data['isbn'])->firstOrFail();

        $response->assertRedirect("/books/{$book->id}");

        $this->assertSame($user->id, $book->user_id);
        $this->assertSame($data['title'], $book->title);

        $this->assertDatabaseHas('book_genre', [
            'book_id' => $book->id,
            'genre_id' => $data['genres'][0],
        ]);

        $this->get("/books/{$book->id}")->assertOk();
    }

    // B-011: ISBNの不正・重複
    public function test_b011_invalid_isbn_is_rejected(): void
    {
        $user = User::factory()->create();
        $book = $this->makeBook($user);
        $data = $this->bookPayload();

        $this->actingAs($user);

        foreach ([
            $book->isbn => 'このISBNは既に登録されています。',
            '123456789012' => 'ISBNは13桁の数字で入力してください。',
            '12345678901234' => 'ISBNは13桁の数字で入力してください。',
            '123456789012A' => 'ISBNは13桁の数字で入力してください。',
        ] as $isbn => $message) {
            $isbn = (string) $isbn;

            $this->from('/books/create')
                ->post('/books', array_merge($data, ['isbn' => $isbn]))
                ->assertRedirect('/books/create')
                ->assertSessionHasErrors(['isbn' => $message])
                ->assertSessionHasInput('isbn', $isbn);
        }

        $this->assertDatabaseCount('books', 1);
    }

    // B-012: 書籍入力の不正
    public function test_b012_invalid_book_input_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());

        $data = $this->bookPayload();

        foreach ([
            'title' => ['', str_repeat('a', 256)],
            'author' => ['', str_repeat('a', 256)],
            'published_date' => ['', '2025-02-30'],
            'genres' => [[], [99999999], [
                $data['genres'][0],
                $data['genres'][0],
            ]],
            'description' => [str_repeat('a', 2001)],
            'image_url' => ['invalid-url'],
        ] as $field => $values) {
            foreach ($values as $value) {
                $errorField = $field;

                if ($field === 'genres' && $value !== []) {
                    $errorField = 'genres.0';
                }

                $this->from('/books/create')
                    ->post('/books', array_merge($data, [$field => $value]))
                    ->assertRedirect('/books/create')
                    ->assertSessionHasErrors([$errorField]);
            }
        }

        $this->assertDatabaseCount('books', 0);
    }

    // B-013: 書籍更新とISBN自己重複
    public function test_b013_owner_can_update_book(): void
    {
        $user = User::factory()->create();
        $book = $this->makeBook($user);
        $other = $this->makeBook();
        $data = $this->bookPayload();

        $data['isbn'] = $book->isbn;

        $this->actingAs($user)
            ->put("/books/{$book->id}", $data)
            ->assertRedirect("/books/{$book->id}")
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '書籍を更新しました。');

        $this->assertSame($data['title'], $book->fresh()->title);
        $this->assertSame(
            $data['genres'],
            $book->genres()->pluck('genres.id')->all()
        );

        $this->from("/books/{$book->id}/edit")
            ->put("/books/{$book->id}", array_merge(
                $data,
                ['isbn' => $other->isbn]
            ))
            ->assertRedirect("/books/{$book->id}/edit")
            ->assertSessionHasErrors(['isbn']);

        $this->assertSame($data['isbn'], $book->fresh()->isbn);
    }

    // B-014: 他人の書籍を操作できない
    public function test_b014_other_users_cannot_modify_book(): void
    {
        $book = $this->makeBook();

        $this->actingAs(User::factory()->create());

        $this->get("/books/{$book->id}/edit")->assertForbidden();
        $this->put("/books/{$book->id}", $this->bookPayload())
            ->assertForbidden();
        $this->delete("/books/{$book->id}")->assertForbidden();

        $this->assertSame($book->title, $book->fresh()->title);
    }

    // B-015: 書籍削除と関連データ削除
    public function test_b015_owner_can_delete_book(): void
    {
        $owner = User::factory()->create();
        $book = $this->makeBook($owner);
        $genre = $book->genres()->firstOrFail();
        $review = $this->makeReview($book);

        $owner->favoriteBooks()->attach($book->id);
        $owner->likedReviews()->attach($review->id);

        $this->actingAs($owner)
            ->delete("/books/{$book->id}")
            ->assertRedirect('/books')
            ->assertSessionHas('success', '書籍を削除しました。');

        $this->assertBookRelationsDeleted($book, $review);
        $this->assertModelExists($genre);
    }

    // B-016: レビュー投稿
    public function test_b016_user_can_post_review(): void
    {
        $user = User::factory()->create();
        $book = $this->makeBook();

        $this->actingAs($user)
            ->post("/books/{$book->id}/reviews", [
                'rating' => 5,
                'comment' => 'とても面白い本でした。',
            ])
            ->assertRedirect("/books/{$book->id}")
            ->assertSessionHas('success', 'レビューを投稿しました。');

        $this->assertDatabaseHas('reviews', [
            'book_id' => $book->id,
            'user_id' => $user->id,
            'rating' => 5,
            'comment' => 'とても面白い本でした。',
        ]);

        $this->get("/books/{$book->id}")
            ->assertOk()
            ->assertSee('とても面白い本でした。');
    }

    // B-017: レビューバリデーション
    public function test_b017_invalid_review_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $book = $this->makeBook();

        foreach ([
            'rating' => ['', 0, 6, 2.5],
            'comment' => ['', str_repeat('a', 1001)],
        ] as $field => $values) {
            foreach ($values as $value) {
                $this->from("/books/{$book->id}")
                    ->post("/books/{$book->id}/reviews", array_merge(
                        ['rating' => 4, 'comment' => '感想'],
                        [$field => $value]
                    ))
                    ->assertRedirect("/books/{$book->id}")
                    ->assertSessionHasErrors([$field]);
            }
        }

        $this->assertDatabaseCount('reviews', 0);
    }

    // B-018: レビューの重複防止
    public function test_b018_duplicate_review_is_rejected(): void
    {
        $user = User::factory()->create();
        $book = $this->makeBook();
        $this->makeReview($book, $user);

        $this->actingAs($user)
            ->from("/books/{$book->id}")
            ->post("/books/{$book->id}/reviews", [
                'rating' => 5,
                'comment' => '二重投稿',
            ])
            ->assertRedirect("/books/{$book->id}")
            ->assertSessionHasErrors([
                'rating' => 'この書籍には既にレビューを投稿しています。',
            ]);

        $this->assertDatabaseCount('reviews', 1);
    }

    // B-019: レビュー更新
    public function test_b019_owner_can_update_review(): void
    {
        $review = $this->makeReview($this->makeBook());

        $this->actingAs($review->user);

        $this->get("/reviews/{$review->id}/edit")->assertOk();

        $this->put("/reviews/{$review->id}", [
            'rating' => 5,
            'comment' => '更新した感想',
        ])
            ->assertRedirect("/books/{$review->book_id}")
            ->assertSessionHas('success', 'レビューを更新しました。');

        $this->assertDatabaseHas('reviews', [
            'id' => $review->id,
            'rating' => 5,
            'comment' => '更新した感想',
        ]);
    }

    // B-020: 他人のレビュー操作を拒否
    public function test_b020_other_users_cannot_modify_review(): void
    {
        $review = $this->makeReview($this->makeBook());

        $this->actingAs(User::factory()->create());

        $this->get("/reviews/{$review->id}/edit")
            ->assertForbidden();

        $this->put("/reviews/{$review->id}", [
            'rating' => 1,
            'comment' => '不正更新',
        ])->assertForbidden();

        $this->delete("/reviews/{$review->id}")
            ->assertForbidden();

        $this->assertSame($review->comment, $review->fresh()->comment);
    }

    // B-021: レビュー削除
    public function test_b021_owner_can_delete_review(): void
    {
        $review = $this->makeReview($this->makeBook());

        User::factory()->create()
            ->likedReviews()->attach($review->id);

        $this->actingAs($review->user)
            ->delete("/reviews/{$review->id}")
            ->assertRedirect("/books/{$review->book_id}")
            ->assertSessionHas('success', 'レビューを削除しました。');

        $this->assertModelMissing($review);

        $this->assertDatabaseMissing('review_likes', [
            'review_id' => $review->id,
        ]);
    }

    // B-022: ジャンル登録
    public function test_b022_user_can_create_genre(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->post('/genres', ['name' => '新しいジャンル']);

        $genre = Genre::where('name', '新しいジャンル')->firstOrFail();

        $response->assertRedirect("/genres/{$genre->id}")
            ->assertSessionHas('success', 'ジャンルを登録しました。');

        $this->get("/genres/{$genre->id}")
            ->assertOk()
            ->assertSee('ジャンルを登録しました。');

        $this->get("/genres/{$genre->id}")
            ->assertOk()
            ->assertDontSee('ジャンルを登録しました。');
    }

    // B-023: ジャンルの入力エラー
    public function test_b023_invalid_genre_is_rejected(): void
    {
        $genre = $this->makeGenre();

        $this->actingAs(User::factory()->create());

        foreach (['', str_repeat('a', 101), $genre->name] as $name) {
            $this->from('/genres/create')
                ->post('/genres', ['name' => $name])
                ->assertRedirect('/genres/create')
                ->assertSessionHasErrors(['name']);
        }

        $this->assertDatabaseCount('genres', 1);
    }

    // B-024: ジャンル更新
    public function test_b024_user_can_update_genre(): void
    {
        $genre = $this->makeGenre();

        $this->actingAs(User::factory()->create());

        foreach ([$genre->name, '更新ジャンル'] as $name) {
            $this->put("/genres/{$genre->id}", ['name' => $name])
                ->assertRedirect("/genres/{$genre->id}")
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success', 'ジャンルを更新しました。');

            $this->get("/genres/{$genre->id}")
                ->assertOk()
                ->assertSee('ジャンルを更新しました。');

            $this->get("/genres/{$genre->id}")
                ->assertOk()
                ->assertDontSee('ジャンルを更新しました。');

            $this->assertSame($name, $genre->fresh()->name);
        }
    }

    // B-025: 未使用ジャンルの削除
    public function test_b025_unused_genre_can_be_deleted(): void
    {
        $genre = $this->makeGenre();

        $this->actingAs(User::factory()->create())
            ->delete("/genres/{$genre->id}")
            ->assertRedirect('/genres')
            ->assertSessionHas('success', 'ジャンルを削除しました。');

        $this->assertModelMissing($genre);
    }

    // B-026: 使用中ジャンルの削除禁止
    public function test_b026_used_genre_cannot_be_deleted(): void
    {
        $genre = $this->makeGenre();
        $this->makeBook(null, $genre);

        $this->actingAs(User::factory()->create())
            ->delete("/genres/{$genre->id}")
            ->assertRedirect('/genres')
            ->assertSessionHas(
                'error',
                'このジャンルは書籍に使用されているため、削除できません。'
            );

        $this->get('/genres')
            ->assertOk()
            ->assertSee('このジャンルは書籍に使用されているため、削除できません。');

        $this->assertModelExists($genre);

        $this->assertDatabaseHas('book_genre', [
            'genre_id' => $genre->id,
        ]);
    }

    // B-027: ジャンルの書籍件数
    public function test_b027_genre_book_counts(): void
    {
        $genre = $this->makeGenre();
        $unused = $this->makeGenre();

        $this->makeBook(null, $genre);
        $this->makeBook(null, $genre);

        $this->actingAs(User::factory()->create())
            ->get('/genres')
            ->assertOk()
            ->assertViewHas('genres', fn ($genres) => (int) $genres->firstWhere('id', $genre->id)->books_count === 2
                && (int) $genres->firstWhere('id', $unused->id)->books_count === 0
            );
    }

    // B-028: ジャンル詳細のページネーション
    public function test_b028_genre_books_are_paginated(): void
    {
        $genre = $this->makeGenre();

        for ($i = 0; $i < 11; $i++) {
            $this->makeBook(null, $genre);
        }

        $other = $this->makeBook();

        $this->actingAs(User::factory()->create())
            ->get("/genres/{$genre->id}")
            ->assertOk()
            ->assertViewHas('books', fn ($books) => $books->count() === 10
                && $books->total() === 11
            )
            ->assertDontSee($other->title);

        $this->get("/genres/{$genre->id}?page=2")
            ->assertOk()
            ->assertViewHas('books', fn ($books) => $books->count() === 1
            );
    }

    // B-029: お気に入りのトグル
    public function test_b029_favorite_toggle(): void
    {
        $user = User::factory()->create();
        $book = $this->makeBook();

        $this->actingAs($user);

        $key = [
            'user_id' => $user->id,
            'book_id' => $book->id,
        ];

        $url = "/books/{$book->id}/favorites";

        $this->post($url)->assertRedirect("/books/{$book->id}");
        $this->assertDatabaseHas('favorites', $key);

        $this->post($url)->assertRedirect("/books/{$book->id}");
        $this->assertDatabaseMissing('favorites', $key);

        $this->post($url)->assertRedirect("/books/{$book->id}");
        $this->assertDatabaseHas('favorites', $key);
        $this->assertDatabaseCount('favorites', 1);
    }

    // B-030: 本人のお気に入りのみ表示
    public function test_b030_favorites_are_user_specific(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        for ($i = 0; $i < 11; $i++) {
            $user->favoriteBooks()->attach($this->makeBook()->id);
        }

        $otherBook = $this->makeBook();
        $other->favoriteBooks()->attach($otherBook->id);

        $this->actingAs($user)
            ->get('/favorites')
            ->assertOk()
            ->assertViewHas('books', fn ($books) => $books->count() === 10
                && $books->total() === 11
            )
            ->assertDontSee($otherBook->title);

        $this->get('/favorites?page=2')
            ->assertOk()
            ->assertViewHas('books', fn ($books) => $books->count() === 1
            );
    }

    // B-031: いいねのトグル
    public function test_b031_review_like_toggle(): void
    {
        $review = $this->makeReview($this->makeBook());
        $user = User::factory()->create();

        $this->actingAs($user);

        $key = [
            'user_id' => $user->id,
            'review_id' => $review->id,
        ];

        $url = "/reviews/{$review->id}/like";

        $this->post($url)->assertRedirect("/books/{$review->book_id}");
        $this->assertDatabaseHas('review_likes', $key);
        $this->assertSame(1, $review->likedByUsers()->count());

        $this->post($url)->assertRedirect("/books/{$review->book_id}");
        $this->assertDatabaseMissing('review_likes', $key);
        $this->assertSame(0, $review->likedByUsers()->count());

        $this->post($url)->assertRedirect("/books/{$review->book_id}");
        $this->assertDatabaseHas('review_likes', $key);
        $this->assertDatabaseCount('review_likes', 1);
    }

    // B-032: 自己レビューへのいいね禁止
    public function test_b032_user_cannot_like_own_review(): void
    {
        $review = $this->makeReview($this->makeBook());

        $this->actingAs($review->user)
            ->post("/reviews/{$review->id}/like")
            ->assertForbidden()
            ->assertSee('この操作を行う権限がありません。');

        $this->assertDatabaseCount('review_likes', 0);
    }

    // B-033: ユーザーごとのいいね
    public function test_b033_likes_are_user_specific(): void
    {
        $review = $this->makeReview($this->makeBook());
        $first = User::factory()->create();
        $second = User::factory()->create();

        $url = "/reviews/{$review->id}/like";

        $this->actingAs($first)->post($url)->assertRedirect();
        $this->actingAs($second)->post($url)->assertRedirect();
        $this->assertSame(2, $review->likedByUsers()->count());

        $this->actingAs($first)->post($url)->assertRedirect();

        $this->assertDatabaseMissing('review_likes', [
            'user_id' => $first->id,
            'review_id' => $review->id,
        ]);

        $this->assertDatabaseHas('review_likes', [
            'user_id' => $second->id,
            'review_id' => $review->id,
        ]);
    }

    // B-034: ランキング上位10冊
    public function test_b034_ranking_is_limited_to_top_ten(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->makeReview(
                $this->makeBook(),
                null,
                ($i % 5) + 1
            );
        }

        $this->get('/ranking')
            ->assertOk()
            ->assertViewHas('rankedBooks', function ($books) {
                $ratings = $books->pluck('reviews_avg_rating')
                    ->map(fn ($value) => (float) $value)
                    ->all();

                $sorted = $ratings;
                rsort($sorted);

                return $books->count() === 10
                    && $ratings === $sorted
                    && min($ratings) === 1.0;
            });
    }

    // B-035: レビュー0件の書籍を除外
    public function test_b035_unrated_books_are_excluded(): void
    {
        $unrated = $this->makeBook();
        $rated = $this->makeBook();

        $this->makeReview($rated);

        $this->get('/ranking')
            ->assertOk()
            ->assertViewHas('rankedBooks', fn ($books) => $books->pluck('id')->all() === [$rated->id]
            )
            ->assertDontSee($unrated->title);
    }

    // B-036: 同点の場合のID昇順
    public function test_b036_ranking_ties_are_stable(): void
    {
        $first = $this->makeBook();
        $second = $this->makeBook();

        $this->makeReview($second, null, 5);
        $this->makeReview($first, null, 5);

        $this->get('/ranking')
            ->assertOk()
            ->assertViewHas('rankedBooks', fn ($books) => $books->pluck('id')->all() === [
                $first->id,
                $second->id,
            ]
            );
    }
}
