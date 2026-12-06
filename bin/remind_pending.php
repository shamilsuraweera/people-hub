<?php
declare(strict_types=1);

/**
 * Reminder automation: nudge approvers about leave requests waiting more than 2 days, and assignees
 * about overdue onboarding tasks. Schedule daily at 09:00:  0 9 * * 1-5 php bin/remind_pending.php
 * Only one reminder per item per day (checked against the notifications table).
 */
require __DIR__ . '/../app/bootstrap.php';

use App\Core\DB;
use App\Services\Notifier;

$sent = 0;
$once = function (int $user, string $msg, string $link) use (&$sent): void {
    if (DB::value('SELECT 1 FROM notifications WHERE user_id=? AND message=? AND DATE(created_at)=CURDATE()', [$user, $msg])) {
        return;
    }
    Notifier::user($user, $msg, $link);
    $sent++;
};

foreach (DB::all(
    "SELECT r.id, r.status, r.start_date, CONCAT(e.first_name,' ',e.last_name) AS name, m.user_id AS mgr_user
     FROM leave_requests r JOIN employees e ON e.id=r.employee_id LEFT JOIN employees m ON m.id=r.manager_id
     WHERE r.status IN ('pending_manager','pending_hr') AND r.created_at < (NOW() - INTERVAL 2 DAY)"
) as $r) {
    $msg = "Reminder: leave request #{$r['id']} from {$r['name']} ({$r['start_date']}) is still waiting for a decision.";
    if ($r['status'] === 'pending_manager' && $r['mgr_user']) {
        $once((int) $r['mgr_user'], $msg, '/leave/approvals');
    } elseif ($r['status'] === 'pending_hr') {
        foreach (DB::all("SELECT DISTINCT u.id FROM users u JOIN role_permissions rp ON rp.role_id=u.role_id JOIN permissions p ON p.id=rp.permission_id WHERE p.code='leave.manage' AND u.is_active=1") as $u) {
            $once((int) $u['id'], $msg, '/leave/approvals');
        }
    }
}
foreach (DB::all("SELECT t.id, t.title, t.assignee_user_id, t.due_date FROM onboarding_tasks t WHERE t.status='open' AND t.due_date < CURDATE() AND t.assignee_user_id IS NOT NULL") as $t) {
    $once((int) $t['assignee_user_id'], "Overdue onboarding task: {$t['title']} (was due {$t['due_date']}).", '/onboarding');
}
echo "Reminders sent: $sent\n";
