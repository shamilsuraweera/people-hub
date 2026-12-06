<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Controller, DB, Validator};
use App\Services\LeaveService;

final class LeaveController extends Controller
{
    public function index(): void
    {
        $emp = Auth::user()['employee_id'] ?? $this->abort(403, 'Your account is not linked to an employee record.');
        $year = (int) date('Y');
        $balances = DB::all(
            'SELECT t.id, t.name, t.code, COALESCE(b.entitled,0) AS entitled, COALESCE(b.used,0) AS used
             FROM leave_types t LEFT JOIN leave_balances b ON b.leave_type_id=t.id AND b.employee_id=? AND b.year=? ORDER BY t.id',
            [$emp, $year]
        );
        foreach ($balances as &$b) {
            $b['available'] = $b['code'] === 'NOPAY' ? null : LeaveService::available((int) $emp, (int) $b['id'], $year);
        }
        $requests = DB::all(
            'SELECT r.*, t.name AS type FROM leave_requests r JOIN leave_types t ON t.id=r.leave_type_id
             WHERE r.employee_id=? ORDER BY r.created_at DESC LIMIT 50',
            [$emp]
        );
        $this->view('leave/index', ['balances' => $balances, 'requests' => $requests, 'year' => $year]);
    }

    public function create(): void
    {
        $this->view('leave/form', [
            'types' => DB::all('SELECT id,name FROM leave_types ORDER BY id'),
            'old' => $_SESSION['old'] ?? [], 'error' => $_SESSION['error'] ?? null,
        ]);
        unset($_SESSION['old'], $_SESSION['error']);
    }

    public function store(): void
    {
        $emp = Auth::user()['employee_id'] ?? $this->abort(403, 'Your account is not linked to an employee record.');
        $errs = Validator::check($_POST, ['leave_type_id' => 'required|int', 'start_date' => 'required|date', 'end_date' => 'required|date', 'reason' => 'max:255']);
        $res = $errs ? ['error' => implode(' ', $errs)] : LeaveService::submit(
            (int) $emp, (int) $_POST['leave_type_id'], $_POST['start_date'], $_POST['end_date'], !empty($_POST['half_day']), trim((string) ($_POST['reason'] ?? ''))
        );
        if (isset($res['error'])) {
            $_SESSION['old'] = $_POST;
            $_SESSION['error'] = $res['error'];
            $this->redirect('/leave/new');
        }
        \App\Core\Audit::log('create', 'leave_request', $res['id']);
        flash('success', 'Leave request submitted.');
        $this->redirect('/leave');
    }

    public function cancel(string $id): void
    {
        $emp = (int) (Auth::user()['employee_id'] ?? 0);
        $ok = LeaveService::cancel((int) $id, $emp);
        flash($ok ? 'success' : 'error', $ok ? 'Request cancelled.' : 'Request cannot be cancelled.');
        $this->redirect('/leave');
    }

    /** Queue of requests the current user may decide. */
    public function approvals(): void
    {
        $this->requireApprover();
        $this->view('leave/approvals', ['rows' => $this->queue(), 'canHr' => can('leave.manage')]);
    }

    public function decide(string $id): void
    {
        $this->requireApprover();
        $r = DB::one('SELECT * FROM leave_requests WHERE id=?', [(int) $id]) ?? $this->abort(404, 'Request not found.');
        $myEmp = (int) (Auth::user()['employee_id'] ?? 0);
        $step = null;
        if ($r['status'] === 'pending_manager' && can('leave.approve') && (int) $r['manager_id'] === $myEmp) {
            $step = 'manager';
        } elseif ($r['status'] === 'pending_hr' && can('leave.manage')) {
            $step = 'hr';
        }
        if (!$step) {
            $this->abort(403, 'You are not allowed to decide this request.');
        }
        $approve = ($_POST['decision'] ?? '') === 'approve';
        $err = LeaveService::decide((int) $id, $step, $approve, (int) Auth::id(), trim((string) ($_POST['comment'] ?? '')));
        flash($err ? 'error' : 'success', $err ?? ($approve ? 'Request approved.' : 'Request rejected.'));
        $this->redirect('/leave/approvals');
    }

    private function requireApprover(): void
    {
        if (!can('leave.approve') && !can('leave.manage')) {
            $this->abort(403, 'You do not have permission to approve leave.');
        }
    }

    private function queue(): array
    {
        $myEmp = (int) (Auth::user()['employee_id'] ?? 0);
        $parts = [];
        $p = [];
        if (can('leave.approve')) {
            $parts[] = "(r.status='pending_manager' AND r.manager_id=?)";
            $p[] = $myEmp;
        }
        if (can('leave.manage')) {
            $parts[] = "r.status='pending_hr'";
        }
        return DB::all(
            "SELECT r.*, t.name AS type, CONCAT(e.first_name,' ',e.last_name) AS employee, e.emp_no
             FROM leave_requests r JOIN leave_types t ON t.id=r.leave_type_id JOIN employees e ON e.id=r.employee_id
             WHERE r.employee_id<>? AND (" . implode(' OR ', $parts) . ') ORDER BY r.created_at',
            [$myEmp, ...$p]
        );
    }
}
