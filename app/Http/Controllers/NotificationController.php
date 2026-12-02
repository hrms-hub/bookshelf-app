<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()
            ->notifications()
            ->get();

        return view('notifications.index', compact('notifications'));
    }

    public function read(
        Request $request,
        string $id
    ): RedirectResponse {
        $notification = DatabaseNotification::query()
            ->findOrFail($id);

        $user = $request->user();

        abort_unless(
            $notification->notifiable_type === $user->getMorphClass()
                && (string) $notification->notifiable_id === (string) $user->id,
            403,
            'この操作を行う権限がありません。'
        );

        // 既読日時が設定済みの場合は変更しない。
        DatabaseNotification::query()
            ->whereKey($notification->id)
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
            ]);

        return redirect()
            ->route('notifications.index')
            ->with('success', '通知を既読にしました。');
    }
}
