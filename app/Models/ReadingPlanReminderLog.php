<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReadingPlanReminderLog extends Model
{
    protected $fillable = [
        'reading_plan_id',
        'reminder_type',
        'target_date',
    ];

    protected $casts = [
        'target_date' => 'date',
    ];

    /**
     * 通知対象の読書計画
     */
    public function readingPlan(): BelongsTo
    {
        return $this->belongsTo(ReadingPlan::class);
    }
}
