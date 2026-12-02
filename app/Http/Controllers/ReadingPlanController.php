<?php

namespace App\Http\Controllers;

use App\Enums\ReadingPlanStatus;
use App\Http\Requests\IndexReadingPlanRequest;
use App\Http\Requests\StoreReadingPlanRequest;
use App\Http\Requests\UpdateReadingPlanRequest;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReadingPlanController extends Controller
{
    public function index(IndexReadingPlanRequest $request): View
    {
        $this->authorize('viewAny', ReadingPlan::class);

        $status = $request->validated('status') ?? 'all';

        $query = $request->user()
            ->readingPlans()
            ->with('book');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $readingPlans = $query
            ->orderBy('target_date')
            ->orderBy('id')
            ->get();

        $currentStatus = $status === 'all' ? '' : $status;

        return view('reading-plans.index', compact(
            'readingPlans',
            'currentStatus'
        ));
    }

    public function create(): View
    {
        $this->authorize('create', ReadingPlan::class);

        $books = Book::orderBy('title')
            ->orderBy('id')
            ->get();

        return view('reading-plans.create', compact('books'));
    }

    public function store(StoreReadingPlanRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($request, $validated): void {
            // 同一ユーザーによる同時登録を直列化する。
            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($request->user()->id);

            $plans = $user->readingPlans();

            $exists = $plans
                ->where('book_id', $validated['book_id'])
                ->where('status', ReadingPlanStatus::InProgress->value)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'book_id' => 'この書籍には進行中の読書計画が既にあります。',
                ])->redirectTo(route('reading-plans.create'));
            }

            $user->readingPlans()->create([
                'book_id' => $validated['book_id'],
                'target_date' => $validated['target_date'],
                'status' => ReadingPlanStatus::InProgress,
                'completed_at' => null,
            ]);
        });

        return redirect()
            ->route('reading-plans.index')
            ->with('success', '読書計画を登録しました。');
    }

    public function edit(ReadingPlan $plan): View
    {
        $this->authorize('update', $plan);

        $readingPlan = $plan->load('book');

        return view('reading-plans.edit', compact('readingPlan'));
    }

    public function update(
        UpdateReadingPlanRequest $request,
        ReadingPlan $plan
    ): RedirectResponse {
        DB::transaction(function () use ($request, $plan): void {
            // 読了処理・期限切れ処理との競合を防止する。
            $lockedPlan = ReadingPlan::query()
                ->lockForUpdate()
                ->findOrFail($plan->id);

            $this->authorize('update', $lockedPlan);

            $lockedPlan->update([
                'target_date' => $request->validated('target_date'),
            ]);
        });

        return redirect()
            ->route('reading-plans.index')
            ->with('success', '読書計画を更新しました。');
    }

    public function complete(ReadingPlan $plan): RedirectResponse
    {
        $this->authorize('complete', $plan);

        $updated = ReadingPlan::whereKey($plan->id)
            ->where('status', ReadingPlanStatus::InProgress->value)
            ->update([
                'status' => ReadingPlanStatus::Completed->value,
                'completed_at' => now(),
            ]);

        if ($updated === 0) {
            return redirect()
                ->route('reading-plans.index')
                ->with('error', 'この読書計画は読了に変更できません。');
        }

        return redirect()
            ->route('reading-plans.index')
            ->with('success', '読了として登録しました。');
    }

    public function destroy(ReadingPlan $plan): RedirectResponse
    {
        $this->authorize('delete', $plan);

        $plan->delete();

        return redirect()
            ->route('reading-plans.index')
            ->with('success', '読書計画を削除しました。');
    }
}
