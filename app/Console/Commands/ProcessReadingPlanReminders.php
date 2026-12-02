<?php

namespace App\Console\Commands;

use App\Services\ReadingPlanReminderService;
use Illuminate\Console\Command;

class ProcessReadingPlanReminders extends Command
{
    protected $signature = 'reading-plans:remind';

    protected $description = '読書計画の期限切れ更新とリマインダー通知を実行する';

    public function handle(
        ReadingPlanReminderService $service
    ): int {
        $result = $service->run();

        $this->info('読書計画の日次処理が完了しました。');
        $this->line('期限切れ更新: '.$result['expired'].'件');
        $this->line('通知作成: '.$result['notifications'].'件');

        return self::SUCCESS;
    }
}
