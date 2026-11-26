<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\User;
use Illuminate\Database\Seeder;

class FavoriteSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::orderBy('id')->get();
        $books = Book::orderBy('id')->get();

        foreach ($users as $index => $user) {
            $count = 3 + ($index % 3);
            $bookIds = [];

            for ($i = 0; $i < $count; $i++) {
                $bookIds[] = $books[
                    ($index + $i) % $books->count()
                ]->id;
            }

            $user->favoriteBooks()
                ->syncWithoutDetaching($bookIds);
        }
    }
}
