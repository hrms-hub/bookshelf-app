<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanReminderType;
use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Carbon\Carbon;
use Illuminate\Notifications\DatabaseNotification;

class AdvancedReadingReminderTest extends BasicFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(
            Carbon::parse('2026-12-10 09:00:00', 'Asia/Tokyo')
        );
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function makePlan(
        int $days,
        ReadingPlanStatus $status = ReadingPlanStatus::InProgress,
        ?User $user = null
    ): ReadingPlan {
        $user = $user ?? User::factory()->create();
        $book = $this->makeBook();

        return ReadingPlan::create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => today()->addDays($days)->toDateString(),
            'status' => $status,
            'completed_at' => $status === ReadingPlanStatus::Completed
                ? now()
                : null,
        ]);
    }

    private function runBatch(): void
    {
        $this->artisan('reading-plans:remind')
            ->assertExitCode(0);
    }

    private function assertReminder(
        ReadingPlan $plan,
        ReadingPlanReminderType $type,
        string $expectedBody
    ): void {
        $notifications = $plan->user->notifications()->get();

        $notification = $notifications->first(
            fn (DatabaseNotification $notification): bool => $notification->data['reading_plan_id'] === $plan->id
                && $notification->data['reminder_type'] === $type->value
        );

        $this->assertNotNull($notification);
        $this->assertSame(ReadingPlanReminder::class, $notification->type);
        $this->assertSame($expectedBody, $notification->data['body']);
        $this->assertSame($type->timing(), $notification->data['timing']);
        $this->assertNull($notification->read_at);

        $this->assertSame(
            $plan->target_date->toDateString(),
            $notification->data['target_date']
        );

        $this->assertDatabaseHas('reading_plan_reminder_logs', [
            'reading_plan_id' => $plan->id,
            'reminder_type' => $type->value,
            'target_date' => $plan->target_date->toDateString(),
        ]);
    }

    // A-034: 期日変更後は新しい期日で通知判定
    public function test_a034_reminders_use_updated_target_date(): void
    {
        $plan = $this->makePlan(3);

        $newDate = today()->addDays(5)->toDateString();

        $this->actingAs($plan->user)
            ->put("/reading-plans/{$plan->id}", [
                'target_date' => $newDate,
            ])
            ->assertRedirect(route('reading-plans.index'));

        // 期日変更時に即時通知しない。
        $this->assertDatabaseCount('notifications', 0);

        // 旧期日の3日前でも通知しない。
        $this->runBatch();

        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('reading_plan_reminder_logs', 0);

        // 新しい期日の3日前に通知する。
        $this->travel(2)->days();

        $this->runBatch();

        $plan->refresh();

        $this->assertSame(
            $newDate,
            $plan->target_date->toDateString()
        );

        $this->assertReminder(
            $plan,
            ReadingPlanReminderType::BeforeThreeDays,
            "『{$plan->book->title}』の読書期限まであと3日です。"
        );

        $this->assertDatabaseCount('notifications', 1);
    }

    // A-035: 期日3日前通知
    public function test_a035_three_days_before_notification(): void
    {
        $plan = $this->makePlan(3);
        $other = User::factory()->create();

        $this->runBatch();

        $this->assertReminder(
            $plan,
            ReadingPlanReminderType::BeforeThreeDays,
            "『{$plan->book->title}』の読書期限まであと3日です。"
        );

        $this->assertSame(0, $other->notifications()->count());

        $this->assertSame(
            ReadingPlanStatus::InProgress,
            $plan->fresh()->status
        );
    }

    // A-036: 期日当日通知
    public function test_a036_due_date_notification(): void
    {
        $plan = $this->makePlan(0);

        $this->runBatch();

        $this->assertReminder(
            $plan,
            ReadingPlanReminderType::OnDueDate,
            "『{$plan->book->title}』の読書期限は本日です。"
        );

        $this->assertSame(
            ReadingPlanStatus::InProgress,
            $plan->fresh()->status
        );
    }

    // A-037: 期日3日後通知
    public function test_a037_three_days_after_notification(): void
    {
        $plan = $this->makePlan(
            -3,
            ReadingPlanStatus::Expired
        );

        $this->runBatch();

        $this->assertReminder(
            $plan,
            ReadingPlanReminderType::AfterThreeDays,
            "『{$plan->book->title}』の読書期限を3日過ぎています。"
        );

        $this->assertSame(
            ReadingPlanStatus::Expired,
            $plan->fresh()->status
        );
    }

    // A-038: 対象外・読了済みは通知しない
    public function test_a038_ineligible_plans_are_not_notified(): void
    {
        foreach ([1, 2, 4, 7] as $days) {
            $this->makePlan($days);
        }

        foreach ([-1, -2, -4, -7] as $days) {
            $this->makePlan($days, ReadingPlanStatus::Expired);
        }

        foreach ([3, 0, -3] as $days) {
            $this->makePlan($days, ReadingPlanStatus::Completed);
        }

        $this->runBatch();

        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('reading_plan_reminder_logs', 0);
    }

    // A-039: 日次バッチ再実行時の重複防止
    public function test_a039_duplicate_notifications_are_prevented(): void
    {
        $plan = $this->makePlan(3);

        $this->makePlan(0);
        $this->makePlan(-3, ReadingPlanStatus::Expired);

        $this->runBatch();
        $this->runBatch();
        $this->runBatch();

        $this->assertDatabaseCount('notifications', 3);
        $this->assertDatabaseCount('reading_plan_reminder_logs', 3);

        // 同じ計画でも新しい期日なら別の履歴として通知する。
        $newDate = today()->addDays(4)->toDateString();

        $this->actingAs($plan->user)
            ->put("/reading-plans/{$plan->id}", [
                'target_date' => $newDate,
            ])
            ->assertRedirect(route('reading-plans.index'));

        $this->assertDatabaseCount('notifications', 3);

        $this->travel(1)->days();

        $this->runBatch();

        $this->assertDatabaseCount('notifications', 4);
        $this->assertDatabaseCount('reading_plan_reminder_logs', 4);

        $this->assertDatabaseHas('reading_plan_reminder_logs', [
            'reading_plan_id' => $plan->id,
            'reminder_type' => 'before_3_days',
            'target_date' => $newDate,
        ]);

        $this->assertSame(
            2,
            $plan->user->notifications()->count()
        );
    }

    // A-040: 昨日以前の進行中計画は自動失効
    public function test_a040_overdue_plans_are_expired(): void
    {
        $plans = collect([
            $this->makePlan(-1),
            $this->makePlan(-3),
            $this->makePlan(-7),
        ]);

        $this->runBatch();

        foreach ($plans as $plan) {
            $this->assertSame(
                ReadingPlanStatus::Expired,
                $plan->fresh()->status
            );

            $this->assertNull(
                $plan->fresh()->completed_at
            );
        }

        // 失効処理後に3日後通知を判定する。
        $this->assertReminder(
            $plans[1],
            ReadingPlanReminderType::AfterThreeDays,
            "『{$plans[1]->book->title}』の読書期限を3日過ぎています。"
        );

        $this->assertDatabaseCount('notifications', 1);
    }

    // A-041: 当日・未来・読了済みの状態は維持
    public function test_a041_other_plan_statuses_are_preserved(): void
    {
        $today = $this->makePlan(0);
        $future = $this->makePlan(5);
        $completed = $this->makePlan(
            -5,
            ReadingPlanStatus::Completed
        );

        $completedAt = $completed
            ->fresh()
            ->completed_at
            ->toDateTimeString();

        $this->runBatch();

        $this->assertSame(
            ReadingPlanStatus::InProgress,
            $today->fresh()->status
        );

        $this->assertSame(
            ReadingPlanStatus::InProgress,
            $future->fresh()->status
        );

        $this->assertSame(
            ReadingPlanStatus::Completed,
            $completed->fresh()->status
        );

        $this->assertSame(
            $completedAt,
            $completed->fresh()->completed_at->toDateTimeString()
        );

        $this->assertSame(
            0,
            $completed->user->notifications()->count()
        );
    }
}
