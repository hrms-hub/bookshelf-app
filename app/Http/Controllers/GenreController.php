<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGenreRequest;
use App\Http\Requests\UpdateGenreRequest;
use App\Models\Genre;
use Illuminate\Support\Facades\DB;

class GenreController extends Controller
{
    public function index()
    {
        $genres = Genre::withCount('books')
            ->orderBy('name')
            ->get();

        return view('genres.index', compact('genres'));
    }

    public function create()
    {
        return view('genres.create');
    }

    public function store(StoreGenreRequest $request)
    {
        $genre = Genre::create($request->validated());

        return redirect()
            ->route('genres.show', $genre)
            ->with('success', 'ジャンルを登録しました。');
    }

    public function show(Genre $genre)
    {
        $books = $genre->books()
            ->with('genres')
            ->orderByDesc('books.created_at')
            ->orderByDesc('books.id')
            ->paginate(10);

        return view('genres.show', compact('genre', 'books'));
    }

    public function edit(Genre $genre)
    {
        return view('genres.edit', compact('genre'));
    }

    public function update(UpdateGenreRequest $request, Genre $genre)
    {
        $genre->update($request->validated());

        return redirect()
            ->route('genres.show', $genre)
            ->with('success', 'ジャンルを更新しました。');
    }

    public function destroy(Genre $genre)
    {
        $deleted = DB::transaction(function () use ($genre) {
            $lockedGenre = Genre::whereKey($genre->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedGenre->books()->exists()) {
                return false;
            }

            $lockedGenre->delete();

            return true;
        });

        if (! $deleted) {
            return redirect()
                ->route('genres.index')
                ->with(
                    'error',
                    'このジャンルは書籍に使用されているため、削除できません。'
                );
        }

        return redirect()
            ->route('genres.index')
            ->with('success', 'ジャンルを削除しました。');
    }
}
