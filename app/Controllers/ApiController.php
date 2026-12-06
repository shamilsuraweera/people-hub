<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Audit, Auth, Controller, DB, Validator};
use App\Models\Employee;
use App\Services\LeaveService;

/** JSON API v1. Authorisation mirrors the web UI: same roles and permissions. */
final class ApiController extends Controller
{
    public function me(): void
    {
        $u = Auth::user();
        $this->json(['data' => ['id' => $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'], 'employee_id' => $u['employee_id']]]);
    }

    public function employees(): void
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = min(100, max(1, (int) ($_GET['per_page'] ?? 20)));
        $res = Employee::search(trim((string) ($_GET['q'] ?? '')), (int) ($_GET['dept'] ?? 0), (string) ($_GET['status'] ?? ''), 'emp_no', 'asc', $page, $per);
        $this->json([
            'data' => array_map([$this, 'employeeView'], $res['rows']),
            'meta' => ['page' => $page, 'per_page' => $per, 'total' => $res['total']],
        ]);
    }

    public function employee(string $id): void
    {
        $e = Employee::find((int) $id);
        $own = $e && (int) Auth::user()['employee_id'] === (int) $e['id'];
        if (!$e || (!$own && !can('employees.view'))) {
            $this->abort($e ? 403 : 404, $e ? 'Forbidden.' : 'Employee not found.');
        }
        $this->json(['data' => $this->employeeView($e)]);
    }

    public function leaveList(): void
    {
        $all = ($_GET['scope'] ?? '') === 'all';
        if ($all && !can('leave.manage')) {
            $this->abort(403, 'scope=all requires leave.manage.');
        }
        $emp = (int) (Auth::user()['employee_id'] ?? 0);
        $rows = DB::all(
            "SELECT r.id, r.employee_id, t.code AS leave_type, r.start_date, r.end_date, r.days, r.status, r.reason
             FROM leave_requests r JOIN leave_types t ON t.id=r.leave_type_id" . ($all ? '' : ' WHERE r.employee_id=?') . ' ORDER BY r.id DESC LIMIT 200',
            $all ? [] : [$emp]
        );
        $this->json(['data' => $rows]);
    }

    public function leaveCreate(): void
    {
        $emp = Auth::user()['employee_id'] ?? $this->abort(403, 'Your account is not linked to an employee record.');
        $b = $this->body();
        $errs = Validator::check($b, ['leave_type_id' => 'required|int', 'start_date' => 'required|date', 'end_date' => 'required|date', 'reason' => 'max:255']);
        if ($errs) {
            $this->json(['error' => 'Validation failed.', 'fields' => $errs], 422);
        }
        $res = LeaveService::submit((int) $emp, (int) $b['leave_type_id'], $b['start_date'], $b['end_date'], !empty($b['half_day']), trim((string) ($b['reason'] ?? '')));
        if (isset($res['error'])) {
            $this->json(['error' => $res['error']], 422);
        }
        Audit::log('create', 'leave_request', $res['id'], ['via' => 'api']);
        $this->json(['data' => DB::one('SELECT id, start_date, end_date, days, status FROM leave_requests WHERE id=?', [$res['id']])], 201);
    }

    public function attendance(): void
    {
        $emp = (int) (Auth::user()['employee_id'] ?? 0);
        if (isset($_GET['employee_id']) && (int) $_GET['employee_id'] !== $emp) {
            if (!can('attendance.view')) {
                $this->abort(403, 'Forbidden.');
            }
            $emp = (int) $_GET['employee_id'];
        }
        $from = Validator::isDate((string) ($_GET['from'] ?? '')) ? $_GET['from'] : date('Y-m-01');
        $to = Validator::isDate((string) ($_GET['to'] ?? '')) ? $_GET['to'] : date('Y-m-t');
        $this->json(['data' => DB::all(
            'SELECT work_date, clock_in, clock_out, hours, status FROM attendance WHERE employee_id=? AND work_date BETWEEN ? AND ? ORDER BY work_date',
            [$emp, $from, $to]
        )]);
    }

    private function employeeView(array $e): array
    {
        $o = ['id' => (int) $e['id'], 'emp_no' => $e['emp_no'], 'first_name' => $e['first_name'], 'last_name' => $e['last_name'],
            'email' => $e['email'], 'department' => $e['department'] ?? null, 'designation' => $e['designation'] ?? null,
            'hire_date' => $e['hire_date'], 'status' => $e['status']];
        if (can('employees.manage')) {
            $o['basic_salary'] = (float) $e['basic_salary'];
        }
        return $o;
    }

    private function body(): array
    {
        $j = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($j)) {
            $this->json(['error' => 'Body must be a JSON object.'], 400);
        }
        return $j;
    }
}
