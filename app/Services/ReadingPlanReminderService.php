<?php

namespace App\Services;

use App\Enums\ReadingPlanReminderType;
use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Models\ReadingPlanReminderLog;
use App\Notifications\ReadingPlanReminder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ReadingPlanReminderService
{
    /**
     * 読書計画の期限切れ処理とリマインダー通知を実行する。
     *
     * @return array{expired: int, notifications: int}
     */
    public function run(): array
    {
        $today = today()->toImmutable();

        // 期日翌日以降の進行中計画を失効させる。
        $expiredCount = ReadingPlan::query()
            ->where('status', ReadingPlanStatus::InProgress->value)
            ->where('target_date', '<', $today->toDateString())
            ->update([
                'status' => ReadingPlanStatus::Expired->value,
            ]);

        $notificationCount = 0;

        // 通知対象の候補を取得する。
        ReadingPlan::query()
            ->where(function ($query) use ($today) {
                $query->where(function ($query) use ($today) {
                    $query
                        ->where('status', ReadingPlanStatus::InProgress->value)
                        ->whereIn('target_date', [
                            $today->toDateString(),
                            $today->addDays(3)->toDateString(),
                        ]);
                })->orWhere(function ($query) use ($today) {
                    $query
                        ->where('status', ReadingPlanStatus::Expired->value)
                        ->where(
                            'target_date',
                            $today->subDays(3)->toDateString()
                        );
                });
            })
            ->chunkById(100, function ($plans) use (
                $today,
                &$notificationCount
            ) {
                foreach ($plans as $plan) {
                    if ($this->sendReminder($plan->id, $today)) {
                        $notificationCount++;
                    }
                }
            });

        return [
            'expired' => $expiredCount,
            'notifications' => $notificationCount,
        ];
    }

    private function sendReminder(
        int $planId,
        CarbonImmutable $today
    ): bool {
        return DB::transaction(function () use ($planId, $today) {
            // 同一計画に対するバッチの並行実行を制御する。
            $plan = ReadingPlan::query()
                ->lockForUpdate()
                ->find($planId);

            if ($plan === null) {
                return false;
            }

            // 期日変更や読了が行われていないか再確認する。
            $type = $this->resolveReminderType($plan, $today);

            if ($type === null) {
                return false;
            }

            $log = ReadingPlanReminderLog::firstOrCreate([
                'reading_plan_id' => $plan->id,
                'reminder_type' => $type->value,
                'target_date' => $plan->target_date->toDateString(),
            ]);

            if (! $log->wasRecentlyCreated) {
                return false;
            }

            $plan->load(['book', 'user']);

            // 通知と送信履歴を同一トランザクションで確定する。
            $plan->user->notifyNow(
                new ReadingPlanReminder($plan, $type)
            );

            return true;
        });
    }

    private function resolveReminderType(
        ReadingPlan $plan,
        CarbonImmutable $today
    ): ?ReadingPlanReminderType {
        $target = $plan->target_date->toDateString();

        if ($plan->status === ReadingPlanStatus::InProgress) {
            if ($target === $today->addDays(3)->toDateString()) {
                return ReadingPlanReminderType::BeforeThreeDays;
            }

            if ($target === $today->toDateString()) {
                return ReadingPlanReminderType::OnDueDate;
            }
        }

        if (
            $plan->status === ReadingPlanStatus::Expired
            && $target === $today->subDays(3)->toDateString()
        ) {
            return ReadingPlanReminderType::AfterThreeDays;
        }

        return null;
    }
}
