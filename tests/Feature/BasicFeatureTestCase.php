<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class BasicFeatureTestCase extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private runDatabaseRefresh;
    }

    private int $serial = 0;

    public function refreshDatabase(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('mysql', config('database.default'));

        $this->assertSame(
            'bookshelf_testing',
            DB::selectOne('SELECT DATABASE() AS db', [], false)->db
        );

        $this->runDatabaseRefresh();
    }

    protected function makeGenre(): Genre
    {
        return Genre::create([
            'name' => 'テストジャンル'.++$this->serial,
        ]);
    }

    protected function bookPayload(?Genre $genre = null): array
    {
        $genre = $genre ?? $this->makeGenre();

        return [
            'title' => 'テスト書籍'.++$this->serial,
            'author' => 'テスト著者',
            'isbn' => sprintf('978%010d', $this->serial),
            'published_date' => '2025-01-01',
            'description' => 'テスト用の書籍説明',
            'image_url' => 'https://example.com/book.jpg',
            'genres' => [$genre->id],
        ];
    }

    protected function makeBook(
        ?User $user = null,
        ?Genre $genre = null,
        array $attributes = []
    ): Book {
        $user = $user ?? User::factory()->create();

        $data = $this->bookPayload($genre);
        $genres = $data['genres'];

        unset($data['genres']);

        $book = Book::create(array_merge(
            $data,
            ['user_id' => $user->id],
            $attributes
        ));

        $book->genres()->sync($genres);

        return $book;
    }

    protected function makeReview(
        Book $book,
        ?User $user = null,
        int $rating = 4
    ): Review {
        $user = $user ?? User::factory()->create();

        return Review::create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'rating' => $rating,
            'comment' => 'テストレビュー',
        ]);
    }

    protected function assertBookRelationsDeleted(
        Book $book,
        Review $review
    ): void {
        $this->assertModelMissing($book);
        $this->assertModelMissing($review);

        $this->assertDatabaseMissing('book_genre', [
            'book_id' => $book->id,
        ]);

        $this->assertDatabaseMissing('favorites', [
            'book_id' => $book->id,
        ]);

        $this->assertDatabaseMissing('review_likes', [
            'review_id' => $review->id,
        ]);
    }
}
