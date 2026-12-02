<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;

class AdvancedReadingReportTest extends BasicFeatureTestCase
{
    private function makePlan(
        User $user,
        Book $book,
        ReadingPlanStatus $status
    ): ReadingPlan {
        return ReadingPlan::create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => $status === ReadingPlanStatus::Expired
                ? today()->subDay()->toDateString()
                : today()->addDays(7)->toDateString(),
            'status' => $status,
            'completed_at' => $status === ReadingPlanStatus::Completed
                ? now()
                : null,
        ]);
    }

    // A-014: 本人のレビューだけを集計
    public function test_a014_report_summary_is_user_specific(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->get('/reports')
            ->assertRedirect(route('login'));

        $this->actingAs($user);

        $empty = $this->get('/reports')
            ->assertOk()
            ->viewData('stats');

        $this->assertSame(0, $empty['summary']['total_reviews']);
        $this->assertSame(0, $empty['summary']['books_read']);
        $this->assertSame(0.0, $empty['summary']['average_rating']);
        $this->assertSame([0, 0, 0, 0, 0], $empty['rating_distribution']->all());
        $this->assertCount(0, $empty['top_rated_books']);
        $this->assertCount(0, $empty['genre_ratings']);

        $book1 = $this->makeBook();
        $book2 = $this->makeBook();
        $book3 = $this->makeBook();

        $this->makeReview($book1, $user, 5);
        $this->makeReview($book2, $user, 2);

        $this->makeReview($book1, $other, 1);
        $this->makeReview($book3, $other, 5);

        $stats = $this->get('/reports')
            ->assertOk()
            ->assertViewIs('reports.index')
            ->viewData('stats');

        $this->assertSame(2, $stats['summary']['total_reviews']);
        $this->assertEquals(3.5, $stats['summary']['average_rating']);
        $this->assertSame(0, $stats['summary']['books_read']);
    }

    // A-015: 読了冊数は完了済みのユニーク書籍数
    public function test_a015_books_read_counts_unique_completed_books(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $book1 = $this->makeBook();
        $book2 = $this->makeBook();
        $book3 = $this->makeBook();
        $book4 = $this->makeBook();
        $book5 = $this->makeBook();

        $this->makePlan($user, $book1, ReadingPlanStatus::Completed);
        $this->makePlan($user, $book1, ReadingPlanStatus::Completed);
        $this->makePlan($user, $book1, ReadingPlanStatus::InProgress);

        $this->makePlan($user, $book2, ReadingPlanStatus::Completed);
        $this->makePlan($user, $book3, ReadingPlanStatus::InProgress);
        $this->makePlan($user, $book4, ReadingPlanStatus::Expired);

        $this->makePlan($other, $book3, ReadingPlanStatus::Completed);

        $this->makeReview($book5, $user, 5);

        $stats = $this->actingAs($user)
            ->get('/reports')
            ->assertOk()
            ->viewData('stats');

        $this->assertSame(2, $stats['summary']['books_read']);
        $this->assertSame(1, $stats['summary']['total_reviews']);
    }

    // A-016: 5段階評価分布
    public function test_a016_rating_distribution_is_correct(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        foreach ([1, 2, 2, 3, 4, 5, 5, 5] as $rating) {
            $this->makeReview($this->makeBook(), $user, $rating);
        }

        $this->makeReview($this->makeBook(), $other, 5);

        $stats = $this->actingAs($user)
            ->get('/reports')
            ->assertOk()
            ->viewData('stats');

        $this->assertSame(
            [1, 2, 1, 1, 3],
            $stats['rating_distribution']->all()
        );

        $this->assertSame(8, $stats['summary']['total_reviews']);
    }

    // A-017: 本人の高評価書籍TOP5
    public function test_a017_top_rated_books_are_limited_and_sorted(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $expected = [];

        foreach ([4, 5, 4, 5, 4, 5, 3] as $rating) {
            $book = $this->makeBook();

            $this->makeReview($book, $user, $rating);

            if ($rating >= 4) {
                $expected[] = [
                    'id' => $book->id,
                    'rating' => $rating,
                ];
            }
        }

        $otherBook = $this->makeBook();
        $this->makeReview($otherBook, $other, 5);

        usort(
            $expected,
            fn (array $a, array $b): int => ($b['rating'] <=> $a['rating'])
                ?: ($a['id'] <=> $b['id'])
        );

        $expected = array_slice($expected, 0, 5);

        $response = $this->actingAs($user)
            ->get('/reports')
            ->assertOk();

        $books = $response->viewData('stats')['top_rated_books'];

        $this->assertCount(5, $books);

        $this->assertSame(
            array_column($expected, 'id'),
            $books->pluck('id')->all()
        );

        $this->assertSame(
            array_column($expected, 'rating'),
            $books->pluck('rating')->all()
        );

        foreach ($expected as $book) {
            $response->assertSee(route('books.show', $book['id']));
        }

        $response->assertDontSee(route('books.show', $otherBook->id));
    }

    // A-018: ジャンル別平均評価・件数TOP5
    public function test_a018_genre_ratings_are_correct(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $genres = collect(range(1, 6))
            ->map(fn () => $this->makeGenre());

        $book1 = $this->makeBook(null, $genres[0]);
        $book1->genres()->attach($genres[1]->id);

        $this->makeReview($book1, $user, 5);
        $this->makeReview($book1, $other, 1);

        $book2 = $this->makeBook(null, $genres[0]);
        $this->makeReview($book2, $user, 3);

        $ratings = [4, 3, 2, 1];

        foreach ($ratings as $index => $rating) {
            $book = $this->makeBook(null, $genres[$index + 2]);

            $this->makeReview($book, $user, $rating);
        }

        $otherGenre = $this->makeGenre();
        $otherBook = $this->makeBook(null, $otherGenre);

        $this->makeReview($otherBook, $other, 5);

        $response = $this->actingAs($user)
            ->get('/reports')
            ->assertOk();

        $results = $response->viewData('stats')['genre_ratings'];

        $this->assertCount(5, $results);

        $this->assertSame([
            $genres[1]->id,
            $genres[0]->id,
            $genres[2]->id,
            $genres[3]->id,
            $genres[4]->id,
        ], $results->pluck('id')->all());

        $this->assertSame(
            [5.0, 4.0, 4.0, 3.0, 2.0],
            $results->pluck('average_rating')->all()
        );

        $this->assertSame(
            [1, 2, 1, 1, 1],
            $results->pluck('count')->all()
        );

        foreach ($results as $genre) {
            $response->assertSee(route('genres.show', $genre['id']));
        }

        $response->assertDontSee(route('genres.show', $otherGenre->id));
    }
}
