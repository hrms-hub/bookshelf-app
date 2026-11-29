<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use App\Models\Genre;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class BookController extends Controller
{
    public function index()
    {
        $books = Book::with('genres')
            ->withAvg('reviews', 'rating')
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(10);

        return view('books.index', compact('books'));
    }

    public function create()
    {
        $this->authorize('create', Book::class);

        $genres = Genre::orderBy('name')->get();

        return view('books.create', compact('genres'));
    }

    public function store(StoreBookRequest $request)
    {
        $validated = $request->validated();

        $book = DB::transaction(function () use ($request, $validated) {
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

    public function show(Book $book)
    {
        $book->load([
            'user',
            'genres',
            'reviews.user',
            'reviews.likedByUsers',
        ]);

        $book->mergeCasts([
            'published_date' => 'string',
        ]);

        return view('books.show', compact('book'));
    }

    public function edit(Book $book)
    {
        $this->authorize('update', $book);

        $book->load('genres');

        $book->mergeCasts([
            'published_date' => 'string',
        ]);

        $genres = Genre::orderBy('name')->get();

        return view('books.edit', compact('book', 'genres'));
    }

    public function update(UpdateBookRequest $request, Book $book)
    {
        $validated = $request->validated();

        DB::transaction(function () use ($book, $validated) {
            $book->update(
                Arr::except($validated, ['genres'])
            );

            $book->genres()->sync($validated['genres']);
        });

        return redirect()
            ->route('books.show', $book)
            ->with('success', '書籍を更新しました。');
    }

    public function destroy(Book $book)
    {
        $this->authorize('delete', $book);

        DB::transaction(function () use ($book) {
            $book->delete();
        });

        return redirect()
            ->route('books.list')
            ->with('success', '書籍を削除しました。');
    }
}
