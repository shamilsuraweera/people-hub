<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Audit, Auth, Controller, DB, Validator};
use App\Services\{AbsenceService, AttendanceService};

final class AttendanceController extends Controller
{
    public function index(): void
    {
        $emp = Auth::user()['employee_id'];
        $period = $this->period();
        $mine = $emp ? DB::all("SELECT * FROM attendance WHERE employee_id=? AND DATE_FORMAT(work_date,'%Y-%m')=? ORDER BY work_date DESC", [$emp, $period]) : [];
        $today = $emp ? DB::one('SELECT * FROM attendance WHERE employee_id=? AND work_date=CURDATE()', [$emp]) : null;
        $team = can('attendance.view') ? AttendanceService::monthSummary($period) : [];
        $absent = $team ? AttendanceService::absentDays($period) : [];
        $empId = $emp ? (int) $emp : 0;
        $this->view('attendance/index', [
            'myAbsent' => $empId ? AbsenceService::datesFor($empId, $period) : [],
            'myQueries' => $empId ? AbsenceService::queriesFor($empId, $period) : [],
            'periodLocked' => \App\Services\PayrollService::periodLocked($period),
            'openQueries' => can('attendance.manage') ? AbsenceService::openQueries($period) : [],
            'mine' => $mine, 'today' => $today, 'team' => $team, 'absent' => $absent, 'period' => $period, 'hasEmp' => (bool) $emp]);
    }

    public function raiseQuery(): void
    {
        $emp = Auth::user()['employee_id'] ?? $this->abort(403, 'Your account is not linked to an employee record.');
        $date = (string) ($_POST['work_date'] ?? '');
        $err = Validator::isDate($date) ? AbsenceService::raise((int) $emp, $date, (string) ($_POST['note'] ?? '')) : 'Invalid date.';
        flash($err ? 'error' : 'success', $err ?? 'Your query was sent to HR.');
        $this->redirect('/attendance?period=' . (Validator::isDate($date) ? substr($date, 0, 7) : date('Y-m')));
    }

    public function resolveQuery(string $id): void
    {
        $err = AbsenceService::resolve((int) $id, (int) Auth::id(), (string) ($_POST['resolution'] ?? ''));
        flash($err ? 'error' : 'success', $err ?? 'Query resolved.');
        $period = (string) ($_POST['period'] ?? '');
        $this->redirect('/attendance' . (preg_match('/^\d{4}-\d{2}$/', $period) ? '?period=' . $period : ''));
    }

    public function clock(): void
    {
        $emp = Auth::user()['employee_id'] ?? $this->abort(403, 'Your account is not linked to an employee record.');
        flash('success', AttendanceService::clock((int) $emp));
        $this->redirect('/attendance');
    }

    public function importForm(): void
    {
        $this->view('attendance/import', ['report' => $_SESSION['att_report'] ?? null]);
        unset($_SESSION['att_report']);
    }

    public function import(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2_000_000 || strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'csv') {
            flash('error', 'Upload a .csv file up to 2 MB.');
            $this->redirect('/attendance/import');
        }
        $res = AttendanceService::importCsv($f['tmp_name']);
        Audit::log('import', 'attendance', null, ['imported' => $res['imported'], 'rejected' => count($res['errors'])]);
        $_SESSION['att_report'] = $res;
        $this->redirect('/attendance/import');
    }

    /** One employee's month with the manual add/correct form (view: attendance.view, change: attendance.manage). */
    public function employee(string $id): void
    {
        $emp = DB::one("SELECT id, emp_no, CONCAT(first_name,' ',last_name) AS name, hire_date FROM employees WHERE id=?", [(int) $id]) ?? $this->abort(404, 'Employee not found.');
        $period = $this->period();
        $records = DB::all("SELECT * FROM attendance WHERE employee_id=? AND DATE_FORMAT(work_date,'%Y-%m')=? ORDER BY work_date DESC", [$emp['id'], $period]);
        $date = Validator::isDate((string) ($_GET['date'] ?? '')) ? $_GET['date'] : '';
        $edit = $date ? DB::one('SELECT * FROM attendance WHERE employee_id=? AND work_date=?', [$emp['id'], $date]) : null;
        $this->view('attendance/employee', [
            'emp' => $emp, 'period' => $period, 'records' => $records, 'date' => $date, 'edit' => $edit,
            'locked' => \App\Services\PayrollService::periodLocked($period),
            'absentDates' => AttendanceService::absentDates($period)[(int) $emp['id']] ?? [],
        ]);
    }

    public function save(string $id): void
    {
        $date = (string) ($_POST['work_date'] ?? '');
        $res = AttendanceService::saveManual(
            (int) $id, $date, $_POST['clock_in'] ?? null, $_POST['clock_out'] ?? null, !empty($_POST['absent']), (string) ($_POST['reason'] ?? ''), Auth::id()
        );
        flash(isset($res['error']) ? 'error' : 'success', $res['error'] ?? 'Attendance saved.');
        $this->redirect("/attendance/employee/$id?period=" . (Validator::isDate($date) ? substr($date, 0, 7) : date('Y-m')) . (isset($res['error']) && Validator::isDate($date) ? "&date=$date" : ''));
    }

    public function deleteRecord(string $id): void
    {
        $r = DB::one('SELECT employee_id, work_date FROM attendance WHERE id=?', [(int) $id]) ?? $this->abort(404, 'Record not found.');
        $err = AttendanceService::deleteRecord((int) $id, (string) ($_POST['reason'] ?? ''));
        flash($err ? 'error' : 'success', $err ?? 'Record deleted.');
        $this->redirect('/attendance/employee/' . (int) $r['employee_id'] . '?period=' . substr($r['work_date'], 0, 7));
    }

    private function period(): string
    {
        $p = (string) ($_GET['period'] ?? date('Y-m'));
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p) ? $p : date('Y-m');
    }
}
