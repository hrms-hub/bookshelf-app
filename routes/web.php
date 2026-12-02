<?php

use App\Http\Controllers\BookController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\GenreController;
use App\Http\Controllers\IsbnSearchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\ReadingPlanController;
use App\Http\Controllers\ReadingReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReviewLikeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// 公開ページ：書籍一覧・詳細
Route::get('/', [BookController::class, 'index'])
    ->name('books.index');

Route::get('/books', [BookController::class, 'index'])
    ->name('books.list');

Route::get('/books/{book}', [BookController::class, 'show'])
    ->whereNumber('book')
    ->name('books.show');

// ログイン必須
Route::middleware('auth')->group(function () {

    // 書籍管理
    Route::get('/books/create', [BookController::class, 'create'])
        ->name('books.create');

    Route::post('/books', [BookController::class, 'store'])
        ->name('books.store');

    Route::get('/books/{book}/edit', [BookController::class, 'edit'])
        ->whereNumber('book')
        ->name('books.edit');

    Route::put('/books/{book}', [BookController::class, 'update'])
        ->whereNumber('book')
        ->name('books.update');

    Route::delete('/books/{book}', [BookController::class, 'destroy'])
        ->whereNumber('book')
        ->name('books.destroy');

    // レビュー管理
    Route::post('/books/{book}/reviews', [ReviewController::class, 'store'])
        ->whereNumber('book')
        ->name('reviews.store');

    Route::get('/reviews/{review}/edit', [ReviewController::class, 'edit'])
        ->whereNumber('review')
        ->name('reviews.edit');

    Route::put('/reviews/{review}', [ReviewController::class, 'update'])
        ->whereNumber('review')
        ->name('reviews.update');

    Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])
        ->whereNumber('review')
        ->name('reviews.destroy');

    // お気に入り
    Route::get('/favorites', [FavoriteController::class, 'index'])
        ->name('favorites.index');

    Route::post('/books/{book}/favorites', [FavoriteController::class, 'toggle'])
        ->whereNumber('book')
        ->name('favorites.toggle');

    // レビューいいね
    Route::post('/reviews/{review}/like', [ReviewLikeController::class, 'toggle'])
        ->whereNumber('review')
        ->name('reviews.like');
});

// ランキング：ゲスト閲覧可能
Route::get('/ranking', [
    RankingController::class,
    'index',
])->name('ranking.index');

// ジャンル管理：ログイン必須
Route::middleware('auth')->group(function () {
    Route::resource(
        'genres',
        GenreController::class
    );
});

Route::get('/books/isbn/{isbn}', IsbnSearchController::class)
    ->middleware('auth')
    ->name('books.isbn');

// 読書計画管理
Route::middleware('auth')->group(function () {
    Route::get('/reading-plans', [ReadingPlanController::class, 'index'])
        ->name('reading-plans.index');

    Route::get('/reading-plans/create', [ReadingPlanController::class, 'create'])
        ->name('reading-plans.create');

    Route::post('/reading-plans', [ReadingPlanController::class, 'store'])
        ->name('reading-plans.store');

    Route::get('/reading-plans/{plan}/edit', [ReadingPlanController::class, 'edit'])
        ->whereNumber('plan')
        ->name('reading-plans.edit');

    Route::put('/reading-plans/{plan}', [ReadingPlanController::class, 'update'])
        ->whereNumber('plan')
        ->name('reading-plans.update');

    Route::post('/reading-plans/{plan}/complete', [ReadingPlanController::class, 'complete'])
        ->whereNumber('plan')
        ->name('reading-plans.complete');

    Route::delete('/reading-plans/{plan}', [ReadingPlanController::class, 'destroy'])
        ->whereNumber('plan')
        ->name('reading-plans.destroy');
});

// マイ読書レポート
Route::get('/reports', [ReadingReportController::class, 'index'])
    ->middleware('auth')
    ->name('reports.index');

// 通知一覧・既読管理
Route::middleware('auth')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');

    Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])
        ->whereUuid('id')
        ->name('notifications.read');
});
