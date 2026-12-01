<?php

namespace Database\Seeders;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReadingPlanSeeder extends Seeder
{
    public function run(): void
    {
        $today = Carbon::today();

        $plans = [
            [
                'user_id' => 1,
                'book_id' => 1,
                'target_date' => $today->copy()->addDays(3),
            ],
            [
                'user_id' => 1,
                'book_id' => 2,
                'target_date' => $today->copy(),
            ],
            [
                'user_id' => 1,
                'book_id' => 3,
                'target_date' => $today->copy()->subDays(3),
            ],
            [
                'user_id' => 1,
                'book_id' => 4,
                'target_date' => $today->copy()->addDays(7),
            ],
            [
                'user_id' => 1,
                'book_id' => 5,
                'target_date' => $today->copy()->subDays(10),
                'status' => ReadingPlanStatus::Completed,
                'completed_at' => $today->copy()->subDays(5),
            ],
            [
                'user_id' => 2,
                'book_id' => 6,
                'target_date' => $today->copy()->addDays(5),
            ],
        ];

        DB::transaction(function () use ($plans): void {
            foreach ($plans as $plan) {
                ReadingPlan::create(array_merge([
                    'status' => ReadingPlanStatus::InProgress,
                    'completed_at' => null,
                ], $plan));
            }
        });
    }
}
