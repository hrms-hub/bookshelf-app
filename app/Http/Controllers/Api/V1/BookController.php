<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexBookRequest;
use App\Http\Requests\Api\V1\StoreBookRequest;
use App\Http\Requests\Api\V1\UpdateBookRequest;
use App\Http\Resources\BookDetailResource;
use App\Http\Resources\BookResource;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class BookController extends Controller
{
    /**
     * 書籍一覧API
     */
    public function index(IndexBookRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();

        $query = Book::with('genres')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews');

        $keyword = $validated['keyword'] ?? null;
        $genreId = $validated['genre'] ?? null;

        if ($keyword !== null && $keyword !== '') {
            $query->where(function ($query) use ($keyword) {
                $query->where('title', 'like', '%'.$keyword.'%')
                    ->orWhere('author', 'like', '%'.$keyword.'%');
            });
        }

        if ($genreId !== null) {
            $query->whereHas('genres', function ($query) use ($genreId) {
                $query->where('genres.id', $genreId);
            });
        }

        $books = $query
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(
                $validated['per_page'] ?? 20,
                ['*'],
                'page',
                $validated['page'] ?? 1
            )
            ->withQueryString();

        return BookResource::collection($books);
    }

    /**
     * 書籍詳細API
     */
    public function show(Book $book): BookDetailResource
    {
        $book->load([
            'genres',
            'reviews.user',
        ]);

        $book->loadAvg('reviews', 'rating');
        $book->loadCount('reviews');

        return new BookDetailResource($book);
    }

    /**
     * 書籍登録API
     */
    public function store(StoreBookRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['published_date'] = $validated['published_date'] ?? null;

        $book = DB::transaction(function () use ($request, $validated) {
            $book = $request->user()->books()->create(
                Arr::except($validated, ['genres'])
            );

            $book->genres()->sync($validated['genres']);

            return $book;
        });

        $book->load('genres');
        $book->loadAvg('reviews', 'rating');
        $book->loadCount('reviews');

        return (new BookResource($book))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * 書籍更新API
     */
    public function update(UpdateBookRequest $request, Book $book): BookResource
    {
        $validated = $request->validated();
        $validated['published_date'] = $validated['published_date'] ?? null;

        $validated['description'] = $validated['description'] ?? null;
        $validated['image_url'] = $validated['image_url'] ?? null;

        DB::transaction(function () use ($book, $validated) {
            $book->update(
                Arr::except($validated, ['genres'])
            );

            $book->genres()->sync($validated['genres']);
        });

        $book->refresh();
        $book->load('genres');
        $book->loadAvg('reviews', 'rating');
        $book->loadCount('reviews');

        return new BookResource($book);
    }

    /**
     * 書籍削除API
     */
    public function destroy(Book $book): Response
    {
        $this->authorize('delete', $book);

        DB::transaction(function () use ($book) {
            $book->delete();
        });

        return response()->noContent();
    }
}
