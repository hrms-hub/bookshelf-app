<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanReminderType;
use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

class AdvancedNotificationTest extends BasicFeatureTestCase
{
    private function makeNotification(
        User $user,
        bool $read = false
    ): DatabaseNotification {
        $book = $this->makeBook();

        $plan = ReadingPlan::create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => today()->addDays(3)->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
            'completed_at' => null,
        ]);

        $user->notifyNow(
            new ReadingPlanReminder(
                $plan,
                ReadingPlanReminderType::BeforeThreeDays
            )
        );

        $notification = $user->notifications()
            ->get()
            ->first(
                fn (DatabaseNotification $item): bool => $item->data['reading_plan_id'] === $plan->id
            );

        $this->assertNotNull($notification);

        if ($read) {
            $notification->markAsRead();
        }

        return $notification->fresh();
    }

    // A-042: 本人の通知のみ表示する
    public function test_a042_notifications_are_user_specific(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $unread = $this->makeNotification($user);
        $read = $this->makeNotification($user, true);
        $otherNotification = $this->makeNotification($other);

        $this->get('/notifications')
            ->assertRedirect(route('login'));

        $this->post(route('notifications.read', $unread->id))
            ->assertRedirect(route('login'));

        $response = $this->actingAs($user)
            ->get('/notifications')
            ->assertOk()
            ->assertViewIs('notifications.index');

        $notifications = $response->viewData('notifications');

        $this->assertCount(2, $notifications);

        $this->assertEqualsCanonicalizing(
            [$unread->id, $read->id],
            $notifications->pluck('id')->all()
        );

        $this->assertNull(
            $notifications->firstWhere('id', $unread->id)->read_at
        );

        $this->assertNotNull(
            $notifications->firstWhere('id', $read->id)->read_at
        );

        $response
            ->assertSee($unread->data['body'])
            ->assertSee($read->data['body'])
            ->assertSee('未読')
            ->assertSee(route('notifications.read', $unread->id))
            ->assertDontSee(route('notifications.read', $read->id))
            ->assertDontSee($otherNotification->data['body']);

        $this->assertSame(
            1,
            $user->unreadNotifications()->count()
        );

        // 通知が0件の場合
        $this->actingAs(User::factory()->create())
            ->get('/notifications')
            ->assertOk()
            ->assertSee('通知はありません。');
    }

    // A-043: 本人の通知を既読にする
    public function test_a043_user_can_mark_notification_as_read(): void
    {
        $user = User::factory()->create();

        $notification = $this->makeNotification($user);
        $another = $this->makeNotification($user);

        $url = route('notifications.read', $notification->id);

        $this->actingAs($user)
            ->post($url)
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas(
                'success',
                '通知を既読にしました。'
            );

        $readAt = $notification->fresh()->read_at;

        $this->assertNotNull($readAt);
        $this->assertNull($another->fresh()->read_at);

        $this->get('/notifications')
            ->assertOk()
            ->assertDontSee($url)
            ->assertSee(
                route('notifications.read', $another->id)
            );

        $this->assertSame(
            1,
            $user->unreadNotifications()->count()
        );

        // 再度実行しても最初の既読日時を維持する。
        $this->travel(1)->minutes();

        $this->post($url)
            ->assertRedirect(route('notifications.index'));

        $this->assertSame(
            $readAt->toDateTimeString(),
            $notification->fresh()->read_at->toDateTimeString()
        );
    }

    // A-044: 他人の通知の既読操作は禁止
    public function test_a044_other_users_cannot_read_notification(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $notification = $this->makeNotification($owner);

        $original = $notification->fresh()->getRawOriginal();

        $this->actingAs($other)
            ->post(route('notifications.read', $notification->id))
            ->assertForbidden();

        $this->assertSame(
            $original,
            $notification->fresh()->getRawOriginal()
        );

        $this->assertNull(
            $notification->fresh()->read_at
        );

        // 存在しない通知は404
        $this->post(
            route('notifications.read', (string) Str::uuid())
        )->assertNotFound();
    }
}
