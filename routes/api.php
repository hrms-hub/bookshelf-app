<?php

use App\Http\Controllers\Api\V1\BookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// 応用要件：GETは公開、書き込みは認証必須
Route::prefix('v1')->group(function () {
    Route::get('/books', [BookController::class, 'index'])
        ->name('api.v1.books.index');

    Route::get('/books/{book}', [BookController::class, 'show'])
        ->whereNumber('book')
        ->name('api.v1.books.show');

    Route::post('/books', [BookController::class, 'store'])
        ->middleware('auth:sanctum')
        ->name('api.v1.books.store');

    Route::put('/books/{book}', [BookController::class, 'update'])
        ->whereNumber('book')
        ->middleware('auth:sanctum')
        ->name('api.v1.books.update');

    Route::delete('/books/{book}', [BookController::class, 'destroy'])
        ->whereNumber('book')
        ->middleware('auth:sanctum')
        ->name('api.v1.books.destroy');
});
