<?php

namespace App\Notifications;

use App\Enums\ReadingPlanReminderType;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Notifications\Notification;

class ReadingPlanReminder extends Notification
{
    public function __construct(
        private ReadingPlan $plan,
        private ReadingPlanReminderType $reminderType
    ) {}

    public function via(User $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(User $notifiable): array
    {
        return [
            'reading_plan_id' => $this->plan->id,
            'book_id' => $this->plan->book_id,
            'book_title' => $this->plan->book->title,
            'target_date' => $this->plan->target_date->toDateString(),
            'reminder_type' => $this->reminderType->value,
            'timing' => $this->reminderType->timing(),
            'title' => $this->reminderType->title(),
            'body' => $this->reminderType->body(
                $this->plan->book->title
            ),
        ];
    }
}
