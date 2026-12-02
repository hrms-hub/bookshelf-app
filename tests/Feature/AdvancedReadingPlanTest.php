<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;

class AdvancedReadingPlanTest extends BasicFeatureTestCase
{
    private function makePlan(
        User $user,
        ?Book $book = null,
        ReadingPlanStatus $status = ReadingPlanStatus::InProgress
    ): ReadingPlan {
        $book = $book ?? $this->makeBook();

        return ReadingPlan::create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => $status === ReadingPlanStatus::Expired
                ? today()->subDay()->toDateString()
                : today()->addDays(7)->toDateString(),
            'status' => $status,
            'completed_at' => $status === ReadingPlanStatus::Completed
                ? now()
                : null,
        ]);
    }

    // A-023: 読書計画登録
    public function test_a023_user_can_create_reading_plan(): void
    {
        $user = User::factory()->create();
        $book = $this->makeBook();

        $this->get('/reading-plans')
            ->assertRedirect(route('login'));

        $this->get('/reading-plans/create')
            ->assertRedirect(route('login'));

        $this->actingAs($user);

        $this->get('/reading-plans/create')->assertOk();

        $this->post('/reading-plans', [
            'book_id' => $book->id,
            'target_date' => today()->toDateString(),
        ])
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('success', '読書計画を登録しました。');

        $this->assertDatabaseHas('reading_plans', [
            'user_id' => $user->id,
            'book_id' => $book->id,
            'status' => 'in_progress',
            'completed_at' => null,
        ]);
    }

    // A-024: 入力エラー
    public function test_a024_invalid_plan_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());

        $book = $this->makeBook();

        $data = [
            'book_id' => $book->id,
            'target_date' => today()->toDateString(),
        ];

        $cases = [
            [
                ['book_id' => 99999999],
                'book_id',
                '指定された書籍が存在しません。',
            ],
            [
                ['target_date' => ''],
                'target_date',
                '期日を入力してください。',
            ],
            [
                ['target_date' => today()->subDay()->toDateString()],
                'target_date',
                '期日は今日以降の日付を指定してください。',
            ],
        ];

        foreach ($cases as [$changes, $field, $message]) {
            $this->post('/reading-plans', array_merge($data, $changes))
                ->assertRedirect(route('reading-plans.create'))
                ->assertSessionHasErrors([$field => $message]);
        }

        $this->assertDatabaseCount('reading_plans', 0);
    }

    // A-025: 進行中計画の重複禁止
    public function test_a025_duplicate_active_plan_is_rejected(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);

        $this->actingAs($user)
            ->post('/reading-plans', [
                'book_id' => $plan->book_id,
                'target_date' => today()->addDays(10)->toDateString(),
            ])
            ->assertRedirect(route('reading-plans.create'))
            ->assertSessionHasErrors([
                'book_id' => 'この書籍には進行中の読書計画が既にあります。',
            ]);

        $this->assertDatabaseCount('reading_plans', 1);
    }

    // A-026: 終端状態からの再登録
    public function test_a026_terminal_plans_allow_new_plan(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        foreach ([
            ReadingPlanStatus::Completed,
            ReadingPlanStatus::Expired,
        ] as $status) {
            $plan = $this->makePlan($user, null, $status);

            $this->post('/reading-plans', [
                'book_id' => $plan->book_id,
                'target_date' => today()->addDays(7)->toDateString(),
            ])->assertRedirect(route('reading-plans.index'));

            $this->assertDatabaseHas('reading_plans', [
                'user_id' => $user->id,
                'book_id' => $plan->book_id,
                'status' => 'in_progress',
            ]);
        }

        $this->assertDatabaseCount('reading_plans', 4);
    }

    // A-027: 本人の計画と状態フィルタ
    public function test_a027_plan_status_filter_is_user_specific(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $expected = [];

        foreach (ReadingPlanStatus::cases() as $status) {
            $plan = $this->makePlan($user, null, $status);
            $expected[$status->value] = $plan->id;

            $this->makePlan($other, null, $status);
        }

        $this->actingAs($user);

        $this->get('/reading-plans?status=all')
            ->assertOk()
            ->assertViewHas(
                'readingPlans',
                fn ($plans) => $plans->count() === 3
                    && $plans->every(fn ($plan) => $plan->user_id === $user->id)
            );

        foreach ($expected as $status => $id) {
            $this->get('/reading-plans?status='.$status)
                ->assertOk()
                ->assertViewHas(
                    'readingPlans',
                    fn ($plans) => $plans->pluck('id')->all() === [$id]
                );
        }
    }

    // A-028: 読了処理
    public function test_a028_user_can_complete_active_plan(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);

        $this->actingAs($user)
            ->post("/reading-plans/{$plan->id}/complete")
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('success', '読了として登録しました。');

        $plan->refresh();

        $this->assertSame(ReadingPlanStatus::Completed, $plan->status);
        $this->assertNotNull($plan->completed_at);

        $completedAt = $plan->completed_at->toDateTimeString();

        $this->post("/reading-plans/{$plan->id}/complete")
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('error');

        $this->assertSame(
            $completedAt,
            $plan->fresh()->completed_at->toDateTimeString()
        );

        $expired = $this->makePlan(
            $user,
            null,
            ReadingPlanStatus::Expired
        );

        $this->post("/reading-plans/{$expired->id}/complete")
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('error');

        $this->assertSame(
            ReadingPlanStatus::Expired,
            $expired->fresh()->status
        );
    }

    // A-029: 本人の全状態の計画を削除
    public function test_a029_user_can_delete_own_plans(): void
    {
        $user = User::factory()->create();
        $other = $this->makePlan(User::factory()->create());

        $this->actingAs($user);

        foreach (ReadingPlanStatus::cases() as $status) {
            $plan = $this->makePlan($user, null, $status);

            $this->delete("/reading-plans/{$plan->id}")
                ->assertRedirect(route('reading-plans.index'))
                ->assertSessionHas('success', '読書計画を削除しました。');

            $this->assertModelMissing($plan);
        }

        $this->assertModelExists($other);
    }

    // A-030: 他人の操作を拒否
    public function test_a030_other_users_cannot_modify_plan(): void
    {
        $plan = $this->makePlan(User::factory()->create());
        $original = $plan->fresh()->getRawOriginal();

        $this->actingAs(User::factory()->create());

        $url = '/reading-plans/'.$plan->id;

        $this->get($url.'/edit')->assertForbidden();

        $this->put($url, [
            'target_date' => today()->addDays(20)->toDateString(),
        ])->assertForbidden();

        $this->post($url.'/complete')->assertForbidden();
        $this->delete($url)->assertForbidden();

        $this->assertSame(
            $original,
            $plan->fresh()->getRawOriginal()
        );
    }

    // A-031: 期日変更
    public function test_a031_owner_can_update_target_date(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);
        $date = today()->addDays(20)->toDateString();

        $this->actingAs($user);

        $this->get("/reading-plans/{$plan->id}/edit")
            ->assertOk();

        $this->put("/reading-plans/{$plan->id}", [
            'target_date' => $date,
        ])
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('success', '読書計画を更新しました。');

        $updated = $plan->fresh();

        $this->assertSame($date, $updated->target_date->toDateString());
        $this->assertSame($plan->book_id, $updated->book_id);
        $this->assertSame($plan->user_id, $updated->user_id);
        $this->assertSame(ReadingPlanStatus::InProgress, $updated->status);

        foreach ([
            'book_id' => $this->makeBook()->id,
            'user_id' => User::factory()->create()->id,
            'status' => 'completed',
        ] as $field => $value) {
            $this->put("/reading-plans/{$plan->id}", [
                'target_date' => $date,
                $field => $value,
            ])->assertSessionHasErrors($field);
        }
    }

    // A-032: 過去日への変更禁止
    public function test_a032_past_target_date_is_rejected(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);

        $this->actingAs($user)
            ->put("/reading-plans/{$plan->id}", [
                'target_date' => today()->subDay()->toDateString(),
            ])
            ->assertRedirect(route('reading-plans.edit', $plan))
            ->assertSessionHasErrors([
                'target_date' => '期日は今日以降の日付を指定してください。',
            ]);

        $this->assertSame(
            $plan->target_date->toDateString(),
            $plan->fresh()->target_date->toDateString()
        );
    }

    // A-033: 終端状態の編集禁止
    public function test_a033_terminal_plans_cannot_be_edited(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        foreach ([
            ReadingPlanStatus::Completed,
            ReadingPlanStatus::Expired,
        ] as $status) {
            $plan = $this->makePlan($user, null, $status);
            $original = $plan->fresh()->getRawOriginal();

            $this->get("/reading-plans/{$plan->id}/edit")
                ->assertForbidden();

            $this->put("/reading-plans/{$plan->id}", [
                'target_date' => today()->addDays(30)->toDateString(),
            ])->assertForbidden();

            $this->assertSame(
                $original,
                $plan->fresh()->getRawOriginal()
            );
        }
    }
}
