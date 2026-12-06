<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Audit, Auth, Controller, DB, Validator};
use App\Services\AttendanceService;

final class AttendanceController extends Controller
{
    public function index(): void
    {
        $emp = Auth::user()['employee_id'];
        $period = $this->period();
        $mine = $emp ? DB::all("SELECT * FROM attendance WHERE employee_id=? AND DATE_FORMAT(work_date,'%Y-%m')=? ORDER BY work_date DESC", [$emp, $period]) : [];
        $today = $emp ? DB::one('SELECT * FROM attendance WHERE employee_id=? AND work_date=CURDATE()', [$emp]) : null;
        $team = can('attendance.view') ? AttendanceService::monthSummary($period) : [];
        $this->view('attendance/index', ['mine' => $mine, 'today' => $today, 'team' => $team, 'period' => $period, 'hasEmp' => (bool) $emp]);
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

    private function period(): string
    {
        $p = (string) ($_GET['period'] ?? date('Y-m'));
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p) ? $p : date('Y-m');
    }
}
