<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;

class AdvancedBookTest extends BasicFeatureTestCase
{
    private int $bookSequence = 0;

    private function createSearchBook(
        string $title,
        string $author = 'テスト著者',
        ?Genre $genre = null,
        ?string $createdAt = null
    ): Book {
        $book = Book::factory()->create([
            'user_id' => User::factory()->create()->id,
            'title' => $title,
            'author' => $author,
            'isbn' => sprintf('978%010d', ++$this->bookSequence),
            'published_date' => '2025-01-01',
            'created_at' => $createdAt ?? now(),
        ]);

        $genre = $genre ?? Genre::factory()->create();

        $book->genres()->attach($genre->id);

        return $book;
    }

    private function listedBookIds(string $url): array
    {
        $response = $this->get($url)
            ->assertOk()
            ->assertViewHas('books');

        return $response->viewData('books')->pluck('id')->all();
    }

    // A-001：タイトル・著者の部分一致
    public function test_a001_keyword_search(): void
    {
        $first = $this->createSearchBook('Laravel入門');
        $second = $this->createSearchBook('PHP入門', 'Laravel著者');

        $this->createSearchBook('無関係な書籍');

        $ids = $this->listedBookIds('/books?keyword=Laravel');

        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            $ids
        );
    }

    // A-002：ジャンル絞り込み
    public function test_a002_genre_filter(): void
    {
        $genre = Genre::factory()->create();

        $book = $this->createSearchBook('対象書籍', genre: $genre);

        $this->createSearchBook('対象外書籍');

        $this->assertSame(
            [$book->id],
            $this->listedBookIds('/books?genre='.$genre->id)
        );
    }

    // A-003：複合検索・ページネーション
    public function test_a003_combined_filters_and_pagination(): void
    {
        $genre = Genre::factory()->create();

        for ($i = 1; $i <= 11; $i++) {
            $this->createSearchBook(
                'Laravel '.$i,
                genre: $genre
            );
        }

        $this->createSearchBook('Laravel 対象外ジャンル');

        $this->createSearchBook('対象外タイトル', genre: $genre);

        $response = $this->get('/books?keyword=Laravel&genre='.$genre->id)
            ->assertOk();

        $books = $response->viewData('books');

        $this->assertSame(11, $books->total());
        $this->assertCount(10, $books->items());

        $next = $books->nextPageUrl();

        $this->assertStringContainsString('keyword=Laravel', $next);
        $this->assertStringContainsString('genre='.$genre->id, $next);

        $nextResponse = $this->get($next)->assertOk();

        $this->assertCount(
            1,
            $nextResponse->viewData('books')->items()
        );
    }

    // A-004：新しい順
    public function test_a004_latest_sort(): void
    {
        $old = $this->createSearchBook(
            '古い書籍',
            createdAt: '2025-01-01 00:00:00'
        );

        $new = $this->createSearchBook(
            '新しい書籍',
            createdAt: '2025-02-01 00:00:00'
        );

        $expected = [$new->id, $old->id];

        $this->assertSame($expected, $this->listedBookIds('/books'));

        $this->assertSame(
            $expected,
            $this->listedBookIds('/books?sort=latest')
        );
    }

    // A-005：古い順・タイトル順
    public function test_a005_oldest_and_title_sort(): void
    {
        $old = $this->createSearchBook(
            'Zeta',
            createdAt: '2025-01-01 00:00:00'
        );

        $new = $this->createSearchBook(
            'Alpha',
            createdAt: '2025-02-01 00:00:00'
        );

        $this->assertSame(
            [$old->id, $new->id],
            $this->listedBookIds('/books?sort=oldest')
        );

        $this->assertSame(
            [$new->id, $old->id],
            $this->listedBookIds('/books?sort=title')
        );
    }

    // A-006：評価順・未評価は末尾
    public function test_a006_rating_sort(): void
    {
        $unrated = $this->createSearchBook('未評価書籍');
        $low = $this->createSearchBook('低評価書籍');
        $high = $this->createSearchBook('高評価書籍');

        Review::factory()->create([
            'book_id' => $low->id,
            'user_id' => User::factory()->create()->id,
            'rating' => 2,
        ]);

        foreach ([4, 5] as $rating) {
            Review::factory()->create([
                'book_id' => $high->id,
                'user_id' => User::factory()->create()->id,
                'rating' => $rating,
            ]);
        }

        $this->assertSame(
            [$high->id, $low->id, $unrated->id],
            $this->listedBookIds('/books?sort=rating')
        );
    }

    // A-007：不正なソート指定
    public function test_a007_invalid_sort_is_rejected(): void
    {
        $this->get('/books?sort=invalid')
            ->assertRedirect('/')
            ->assertSessionHasErrors(['sort']);

        $this->get('/')
            ->assertOk()
            ->assertSee('並び順の指定が正しくありません。');
    }

    // A-008：出版日の任意化
    public function test_a008_published_date_is_optional(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();

        $data = [
            'title' => '出版日未設定書籍',
            'author' => 'テスト著者',
            'isbn' => '9784000009999',
            'published_date' => null,
            'genres' => [$genre->id],
        ];

        $this->actingAs($user)
            ->post('/books', $data)
            ->assertSessionHasNoErrors();

        $book = Book::where('isbn', $data['isbn'])->firstOrFail();

        $this->assertNull($book->published_date);

        $this->get('/books/'.$book->id)->assertOk();

        $book->update([
            'published_date' => '2025-01-01',
        ]);

        $this->get('/books/'.$book->id.'/edit')->assertOk();

        $this->put('/books/'.$book->id, $data)
            ->assertSessionHasNoErrors()
            ->assertRedirect('/books/'.$book->id);

        $this->assertNull($book->fresh()->published_date);

        $this->post('/books', array_merge($data, [
            'isbn' => null,
        ]))->assertSessionHasErrors(['isbn']);
    }
}
