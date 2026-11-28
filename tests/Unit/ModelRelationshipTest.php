<?php

namespace Tests\Unit;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use App\Models\Genre;
use App\Models\Review;

class ModelRelationshipTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private runDatabaseRefresh;
    }

    public function refreshDatabase(): void
    {
        // 開発用DBの誤初期化を防止
        $this->assertSame('testing', app()->environment());
        $this->assertSame('mysql', config('database.default'));

        $this->assertSame(
            'bookshelf_testing',
            DB::selectOne('SELECT DATABASE() AS db', [], false)->db
        );

        $this->runDatabaseRefresh();
    }

    /**
     * B-001：UserとBookのリレーション
     */
    public function test_user_and_book_relationship(): void
    {
        // ユーザーを2人作成
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        // ユーザー本人の書籍を2冊作成
        $book1 = Book::factory()->create([
            'user_id' => $user->id,
        ]);

        $book2 = Book::factory()->create([
            'user_id' => $user->id,
        ]);

        // 別のユーザーの書籍を1冊作成
        $otherBook = Book::factory()->create([
            'user_id' => $otherUser->id,
        ]);

        // 本人の書籍だけが取得できること
        $this->assertCount(2, $user->books);

        $this->assertTrue($user->books->contains($book1));
        $this->assertTrue($user->books->contains($book2));
        $this->assertFalse($user->books->contains($otherBook));

        // 書籍から登録者を取得できること
        $this->assertTrue($book1->user->is($user));
        $this->assertTrue($book2->user->is($user));
        $this->assertTrue($otherBook->user->is($otherUser));
    }
        /**
     * B-002：BookとGenreの多対多リレーション
     */
    public function test_book_and_genre_relationship(): void
    {
        $book = Book::factory()->create();

        $genre1 = Genre::factory()->create();
        $genre2 = Genre::factory()->create();
        $otherGenre = Genre::factory()->create();

        // 書籍に2つのジャンルを紐付ける
        $book->genres()->attach([
            $genre1->id,
            $genre2->id,
        ]);

        // 書籍からジャンルを取得できること
        $this->assertCount(2, $book->genres);
        $this->assertTrue($book->genres->contains($genre1));
        $this->assertTrue($book->genres->contains($genre2));
        $this->assertFalse($book->genres->contains($otherGenre));

        // ジャンルから書籍を取得できること
        $this->assertTrue($genre1->books->contains($book));
        $this->assertTrue($genre2->books->contains($book));
        $this->assertFalse($otherGenre->books->contains($book));
    }
        /**
     * B-003：Book・Review・Userの関連付け
     */
    public function test_book_review_and_user_relationship(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $book = Book::factory()->create();
        $otherBook = Book::factory()->create();

        // 対象書籍のレビューを作成
        $review = Review::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);

        // 別の書籍・ユーザーのレビューを作成
        $otherReview = Review::factory()->create([
            'user_id' => $otherUser->id,
            'book_id' => $otherBook->id,
        ]);

        // レビューから書籍・投稿者を取得
        $this->assertTrue($review->book->is($book));
        $this->assertTrue($review->user->is($user));

        // 書籍から対象レビューを取得
        $this->assertCount(1, $book->reviews);
        $this->assertTrue($book->reviews->contains($review));
        $this->assertFalse($book->reviews->contains($otherReview));

        // ユーザーから対象レビューを取得
        $this->assertCount(1, $user->reviews);
        $this->assertTrue($user->reviews->contains($review));
        $this->assertFalse($user->reviews->contains($otherReview));
    }
        /**
     * B-004：レビューの平均評価と件数の集計
     */
    public function test_review_average_rating_and_count(): void
    {
        $book = Book::factory()->create();
        $otherBook = Book::factory()->create();

        // 評価の異なるレビューを4件登録
        foreach ([1, 3, 4, 5] as $rating) {
            Review::factory()->create([
                'book_id' => $book->id,
                'user_id' => User::factory()->create()->id,
                'rating' => $rating,
            ]);
        }

        // 平均評価とレビュー件数を取得
        $result = Book::withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->findOrFail($book->id);

        // 平均評価とレビュー件数を確認
        $this->assertEquals(3.25, $result->reviews_avg_rating);
        $this->assertEquals(4, $result->reviews_count);

        // レビューが存在しない書籍の確認
        $otherResult = Book::withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->findOrFail($otherBook->id);

        $this->assertNull($otherResult->reviews_avg_rating);
        $this->assertEquals(0, $otherResult->reviews_count);
    }
        /**
     * B-005：書籍・レビュー削除時の関連データの確認
     */
    public function test_related_data_is_deleted_correctly(): void
    {
        $user = User::factory()->create();
        $reviewer1 = User::factory()->create();
        $reviewer2 = User::factory()->create();

        $book = Book::factory()->create([
            'user_id' => $user->id,
        ]);

        $genre = Genre::factory()->create();

        // ジャンルの紐付け
        $book->genres()->attach($genre->id);

        // レビューを2件作成
        $review1 = Review::factory()->create([
            'book_id' => $book->id,
            'user_id' => $reviewer1->id,
        ]);

        $review2 = Review::factory()->create([
            'book_id' => $book->id,
            'user_id' => $reviewer2->id,
        ]);

        // お気に入りを登録
        DB::table('favorites')->insert([
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);

        // レビューへのいいねを登録
        DB::table('review_likes')->insert([
            [
                'user_id' => $user->id,
                'review_id' => $review1->id,
            ],
            [
                'user_id' => $user->id,
                'review_id' => $review2->id,
            ],
        ]);

        // レビュー単体を削除
        $review1->delete();

        $this->assertDatabaseMissing('reviews', [
            'id' => $review1->id,
        ]);

        $this->assertDatabaseMissing('review_likes', [
            'review_id' => $review1->id,
        ]);

        // 別のレビューは残っていること
        $this->assertDatabaseHas('reviews', [
            'id' => $review2->id,
        ]);

        // 書籍を削除
        $book->delete();

        $this->assertDatabaseMissing('books', [
            'id' => $book->id,
        ]);

        $this->assertDatabaseMissing('reviews', [
            'book_id' => $book->id,
        ]);

        $this->assertDatabaseMissing('favorites', [
            'book_id' => $book->id,
        ]);

        $this->assertDatabaseMissing('book_genre', [
            'book_id' => $book->id,
        ]);

        $this->assertDatabaseMissing('review_likes', [
            'review_id' => $review2->id,
        ]);

        // ジャンル自体は削除されないこと
        $this->assertDatabaseHas('genres', [
            'id' => $genre->id,
        ]);
    }
}