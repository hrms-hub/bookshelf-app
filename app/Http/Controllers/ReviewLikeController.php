<?php

namespace App\Http\Controllers;

use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewLikeController extends Controller
{
    public function toggle(Request $request, Review $review): RedirectResponse
    {
        $this->authorize('like', $review);

        $result = $request->user()
            ->likedReviews()
            ->toggle($review->id);

        $message = empty($result['attached'])
            ? 'いいねを解除しました。'
            : 'いいねしました。';

        return redirect()
            ->route('books.show', $review->book_id)
            ->with('success', $message);
    }
}
