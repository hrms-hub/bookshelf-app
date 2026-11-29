<?php

namespace App\Policies;

use App\Models\Review;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReviewPolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Review $review): bool
    {
        return $user->id === $review->user_id;
    }

    public function delete(User $user, Review $review): bool
    {
        return $user->id === $review->user_id;
    }

    public function like(User $user, Review $review): Response
    {
        return $user->id !== $review->user_id
            ? Response::allow()
            : Response::deny('この操作を行う権限がありません。');
    }
}
