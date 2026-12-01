<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexBookRequest;
use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use App\Models\Genre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BookController extends Controller
{
    /**
     * 書籍一覧・検索・絞り込み・並び替え
     */
    public function index(IndexBookRequest $request): View
    {
        $filters = $request->validated();

        $query = Book::with('genres')
            ->withAvg('reviews', 'rating');

        if (! empty($filters['keyword']) || ($filters['keyword'] ?? null) === '0') {
            $keyword = $filters['keyword'];

            $query->where(function (Builder $query) use ($keyword): void {
                $query->where('title', 'like', '%'.$keyword.'%')
                    ->orWhere('author', 'like', '%'.$keyword.'%');
            });
        }

        if (! empty($filters['genre'])) {
            $query->whereHas('genres', function (Builder $query) use ($filters): void {
                $query->where('genres.id', $filters['genre']);
            });
        }

        match ($filters['sort'] ?? 'latest') {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'title' => $query->orderBy('title')->orderBy('id'),
            'rating' => $query
                ->orderByRaw('reviews_avg_rating IS NULL ASC')
                ->orderByDesc('reviews_avg_rating')
                ->orderBy('id'),
            default => $query
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
        };

        $books = $query->paginate(10)->withQueryString();

        $genres = Genre::orderBy('name')->get();

        return view('books.index', compact('books', 'genres'));
    }

    /**
     * 書籍登録画面
     */
    public function create(): View
    {
        $this->authorize('create', Book::class);

        $genres = Genre::orderBy('name')->get();

        return view('books.create', compact('genres'));
    }

    /**
     * 書籍登録
     */
    public function store(StoreBookRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['published_date'] = $validated['published_date'] ?? null;

        $book = DB::transaction(function () use ($request, $validated): Book {
            $book = $request->user()->books()->create(
                Arr::except($validated, ['genres'])
            );

            $book->genres()->sync($validated['genres']);

            return $book;
        });

        return redirect()
            ->route('books.show', $book)
            ->with('success', '書籍を登録しました。');
    }

    /**
     * 書籍詳細画面
     */
    public function show(Book $book): View
    {
        $book->load([
            'user',
            'genres',
            'reviews.user',
            'reviews.likedByUsers',
        ]);

        return view('books.show', compact('book'));
    }

    /**
     * 書籍編集画面
     */
    public function edit(Book $book): View
    {
        $this->authorize('update', $book);

        $book->load('genres');

        $genres = Genre::orderBy('name')->get();

        return view('books.edit', compact('book', 'genres'));
    }

    /**
     * 書籍更新
     */
    public function update(UpdateBookRequest $request, Book $book): RedirectResponse
    {
        $validated = $request->validated();
        $validated['published_date'] = $validated['published_date'] ?? null;

        DB::transaction(function () use ($book, $validated): void {
            $book->update(
                Arr::except($validated, ['genres'])
            );

            $book->genres()->sync($validated['genres']);
        });

        return redirect()
            ->route('books.show', $book)
            ->with('success', '書籍を更新しました。');
    }

    /**
     * 書籍削除
     */
    public function destroy(Book $book): RedirectResponse
    {
        $this->authorize('delete', $book);

        DB::transaction(function () use ($book): void {
            $book->delete();
        });

        return redirect()
            ->route('books.list')
            ->with('success', '書籍を削除しました。');
    }
}
