<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Audit, Auth, Controller, DB};
use App\Services\OnboardingService;

final class OnboardingController extends Controller
{
    public function index(): void
    {
        $all = can('onboarding.manage');
        $rows = DB::all(
            "SELECT t.*, e.id AS emp_id, CONCAT(e.first_name,' ',e.last_name) AS employee, e.emp_no,
                    COALESCE(u.name,'Unassigned') AS assignee
             FROM onboarding_tasks t JOIN employees e ON e.id=t.employee_id LEFT JOIN users u ON u.id=t.assignee_user_id
             WHERE " . ($all ? '1=1' : 't.assignee_user_id=?') . ' ORDER BY e.hire_date DESC, e.id, t.due_date, t.id',
            $all ? [] : [Auth::id()]
        );
        $groups = [];
        foreach ($rows as $r) {
            $g = &$groups[$r['emp_id']];
            $g['name'] = $r['employee'];
            $g['emp_no'] = $r['emp_no'];
            $g['tasks'][] = $r;
            $g['done'] = ($g['done'] ?? 0) + ($r['status'] === 'done' ? 1 : 0);
            unset($g);
        }
        $this->view('onboarding/index', ['groups' => $groups, 'all' => $all, 'today' => date('Y-m-d')]);
    }

    public function complete(string $id): void
    {
        $err = OnboardingService::complete((int) $id, (int) Auth::id(), can('onboarding.manage'));
        if (!$err) {
            Audit::log('complete', 'onboarding_task', (int) $id);
        }
        flash($err ? 'error' : 'success', $err ?? 'Task completed.');
        $this->redirect('/onboarding');
    }

    public function start(string $id): void
    {
        $n = OnboardingService::start((int) $id);
        flash($n ? 'success' : 'error', $n ? "Onboarding checklist created ($n tasks)." : 'Checklist already exists or employee not found.');
        $this->redirect('/onboarding');
    }
}
