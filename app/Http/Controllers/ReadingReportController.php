<?php

namespace App\Http\Controllers;

use App\Enums\ReadingPlanStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReadingReportController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $ratingCounts = $user->reviews()
            ->selectRaw('rating, COUNT(*) AS total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $distribution = collect(range(1, 5))
            ->map(fn (int $rating): int => (int) $ratingCounts->get($rating, 0));

        $totalReviews = $distribution->sum();

        $totalRating = $distribution
            ->map(fn (int $count, int $index): int => ($index + 1) * $count)
            ->sum();

        $averageRating = $totalReviews > 0
            ? $totalRating / $totalReviews
            : 0.0;

        $booksRead = $user->readingPlans()
            ->where('status', ReadingPlanStatus::Completed->value)
            ->distinct()
            ->count('book_id');

        $topRatedBooks = $user->reviews()
            ->with('book:id,title,author')
            ->where('rating', '>=', 4)
            ->orderByDesc('rating')
            ->orderBy('book_id')
            ->limit(5)
            ->get()
            ->map(fn ($review): array => [
                'id' => $review->book->id,
                'title' => $review->book->title,
                'author' => $review->book->author,
                'rating' => (int) $review->rating,
            ]);

        $genreRatings = DB::table('reviews')
            ->join('book_genre', 'reviews.book_id', '=', 'book_genre.book_id')
            ->join('genres', 'book_genre.genre_id', '=', 'genres.id')
            ->where('reviews.user_id', $user->id)
            ->select('genres.id', 'genres.name')
            ->selectRaw('AVG(reviews.rating) AS average_rating')
            ->selectRaw('COUNT(*) AS review_count')
            ->groupBy('genres.id', 'genres.name')
            ->orderByDesc('average_rating')
            ->orderBy('genres.id')
            ->limit(5)
            ->get()
            ->map(fn ($genre): array => [
                'id' => (int) $genre->id,
                'name' => $genre->name,
                'average_rating' => (float) $genre->average_rating,
                'count' => (int) $genre->review_count,
            ]);

        $stats = [
            'summary' => [
                'total_reviews' => $totalReviews,
                'books_read' => $booksRead,
                'average_rating' => $averageRating,
            ],
            'rating_distribution' => $distribution,
            'top_rated_books' => $topRatedBooks,
            'genre_ratings' => $genreRatings,
        ];

        return view('reports.index', compact('stats'));
    }
}
