<?php

namespace Database\Seeders;

use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReviewLikeSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::orderBy('id')->get();
        $reviews = Review::orderBy('id')->get();

        foreach ($reviews as $index => $review) {
            $count = $index % 4;

            $userIds = $users
                ->where('id', '!=', $review->user_id)
                ->take($count)
                ->pluck('id')
                ->toArray();

            $review->likedByUsers()
                ->syncWithoutDetaching($userIds);
        }
    }
}
