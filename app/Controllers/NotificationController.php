<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Controller, DB};

final class NotificationController extends Controller
{
    public function index(): void
    {
        $rows = DB::all('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 100', [Auth::id()]);
        $this->view('notifications/index', ['rows' => $rows]);
    }

    public function readAll(): void
    {
        DB::run('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL', [Auth::id()]);
        $this->redirect('/notifications');
    }

    /** Opening a notification marks it read, then follows its link. */
    public function open(string $id): void
    {
        $n = DB::one('SELECT * FROM notifications WHERE id=? AND user_id=?', [(int) $id, Auth::id()]);
        if ($n) {
            DB::run('UPDATE notifications SET read_at=COALESCE(read_at,NOW()) WHERE id=?', [$n['id']]);
        }
        $link = $n['link'] ?? '/notifications';
        $this->redirect(str_starts_with($link, '/') && !str_starts_with($link, '//') ? $link : '/notifications');
    }
}
