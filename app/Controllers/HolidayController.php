<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Audit, Controller};
use App\Services\HolidayService;

final class HolidayController extends Controller
{
    public function index(): void
    {
        $year = (int) ($_GET['year'] ?? date('Y'));
        $year = ($year >= 2000 && $year <= 2100) ? $year : (int) date('Y');
        $report = $_SESSION['holiday_report'] ?? null;
        unset($_SESSION['holiday_report']);
        $this->view('holidays/index', ['year' => $year, 'rows' => HolidayService::forYear($year), 'report' => $report]);
    }

    public function store(): void
    {
        $res = HolidayService::add((string) ($_POST['holiday_date'] ?? ''), (string) ($_POST['name'] ?? ''));
        flash(isset($res['error']) ? 'error' : 'success', $res['error'] ?? 'Holiday added.' . ($res['recalculated'] ? " {$res['recalculated']} pending leave request(s) were recalculated." : ''));
        $this->redirect('/holidays?year=' . (int) substr((string) ($_POST['holiday_date'] ?? date('Y')), 0, 4));
    }

    public function delete(string $id): void
    {
        $h = \App\Core\DB::one('SELECT holiday_date FROM holidays WHERE id=?', [(int) $id]);
        $res = HolidayService::delete((int) $id);
        flash(isset($res['error']) ? 'error' : 'success', $res['error'] ?? 'Holiday removed.' . ($res['recalculated'] ? " {$res['recalculated']} pending leave request(s) were recalculated." : ''));
        $this->redirect('/holidays' . ($h ? '?year=' . (int) substr($h['holiday_date'], 0, 4) : ''));
    }

    public function import(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 200_000 || strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'csv') {
            flash('error', 'Upload a .csv file up to 200 KB.');
            $this->redirect('/holidays');
        }
        $res = HolidayService::importCsv($f['tmp_name']);
        Audit::log('import', 'holiday', null, ['added' => $res['added'], 'skipped' => $res['skipped'], 'rejected' => count($res['errors'])]);
        $_SESSION['holiday_report'] = $res;
        $this->redirect('/holidays');
    }
}
