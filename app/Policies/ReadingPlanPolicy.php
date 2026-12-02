<?php

namespace App\Policies;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReadingPlanPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, ReadingPlan $plan): Response
    {
        if ($user->id !== $plan->user_id) {
            return Response::deny('この操作を行う権限がありません。');
        }

        return $plan->status === ReadingPlanStatus::InProgress
            ? Response::allow()
            : Response::deny('この読書計画は編集できません。');
    }

    public function complete(User $user, ReadingPlan $plan): bool
    {
        return $user->id === $plan->user_id;
    }

    public function delete(User $user, ReadingPlan $plan): bool
    {
        return $user->id === $plan->user_id;
    }
}
