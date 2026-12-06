<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Audit, Auth, Controller, DB};
use App\Services\{AbsenceService, PayrollService};
use Dompdf\Dompdf;

final class PayrollController extends Controller
{
    public function index(): void
    {
        $runs = DB::all(
            "SELECT r.*, COUNT(p.id) AS employees, COALESCE(SUM(p.net),0) AS net, COALESCE(SUM(p.gross+p.epf_employer+p.etf_employer),0) AS cost
             FROM payroll_runs r LEFT JOIN payslips p ON p.run_id=r.id GROUP BY r.id ORDER BY r.period DESC"
        );
        $this->view('payroll/index', ['runs' => $runs]);
    }

    public function generate(): void
    {
        $res = PayrollService::generate(trim((string) ($_POST['period'] ?? '')), (int) Auth::id(), !empty($_POST['include_absences']));
        if (isset($res['error'])) {
            flash('error', $res['error']);
            $this->redirect('/payroll');
        }
        flash('success', 'Payroll calculated. Review it, then ask a different user to approve.');
        $this->redirect('/payroll/' . $res['id']);
    }

    public function show(string $id): void
    {
        $run = $this->run($id);
        $slips = DB::all(
            "SELECT p.*, e.emp_no, CONCAT(e.first_name,' ',e.last_name) AS name FROM payslips p JOIN employees e ON e.id=p.employee_id
             WHERE p.run_id=? ORDER BY e.emp_no",
            [$run['id']]
        );
        $totals = [];
        foreach (['basic', 'allowances', 'no_pay_amount', 'gross', 'epf_employee', 'epf_employer', 'etf_employer', 'apit', 'other_deductions', 'net'] as $k) {
            $totals[$k] = array_sum(array_column($slips, $k));
        }
        $abs = ['days' => 0.0, 'amount' => 0.0, 'people' => 0, 'skipped' => []];
        if ($run['include_absences']) {
            foreach ($slips as $sl) {
                if ($sl['absent_days'] === null) {
                    $abs['skipped'][] = $sl['name'];
                } elseif ((float) $sl['absent_days'] > 0) {
                    $abs['days'] += (float) $sl['absent_days'];
                    $abs['amount'] += round((float) $sl['basic'] / PayrollService::DAY_BASIS * (float) $sl['absent_days'], 2);
                    $abs['people']++;
                }
            }
        }
        $this->view('payroll/show', ['run' => $run, 'slips' => $slips, 'totals' => $totals, 'me' => Auth::id(), 'abs' => $abs]);
    }

    public function approve(string $id): void
    {
        $err = PayrollService::approve((int) $this->run($id)['id'], (int) Auth::id());
        flash($err ? 'error' : 'success', $err ?? 'Payroll approved.');
        $this->redirect("/payroll/$id");
    }

    public function absenceNotice(string $id): void
    {
        $r = AbsenceService::notifyRun((int) $this->run($id)['id']);
        flash(isset($r['error']) ? 'error' : 'success', $r['error'] ?? "Notice sent to {$r['notified']} employee(s).");
        $this->redirect("/payroll/$id");
    }

    public function lock(string $id): void
    {
        $err = PayrollService::lock((int) $this->run($id)['id']);
        flash($err ? 'error' : 'success', $err ?? 'Payroll locked.');
        $this->redirect("/payroll/$id");
    }

    public function bankFile(string $id): void
    {
        $run = $this->run($id);
        if ($run['status'] === 'draft') {
            $this->abort(403, 'The bank file is available once the run is approved.');
        }
        $rows = DB::all(
            "SELECT e.emp_no, CONCAT(e.first_name,' ',e.last_name) AS name, e.bank_name, e.bank_account, p.net
             FROM payslips p JOIN employees e ON e.id=p.employee_id WHERE p.run_id=? ORDER BY e.emp_no",
            [$run['id']]
        );
        Audit::log('export_bank_file', 'payroll_run', (int) $run['id']);
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="bank-transfer-' . $run['period'] . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['emp_no', 'name', 'bank', 'account', 'amount'], ',', '"', '');
        foreach ($rows as $r) {
            fputcsv($out, [$r['emp_no'], $r['name'], $r['bank_name'], $r['bank_account'], number_format((float) $r['net'], 2, '.', '')], ',', '"', '');
        }
        exit;
    }

    public function payslip(string $id, string $emp): void
    {
        [$run, $slip] = $this->slipFor((int) $id, (int) $emp);
        $this->view('payroll/payslip', ['run' => $run, 's' => $slip, 'pdf' => false], 'layout/main');
    }

    public function payslipPdf(string $id, string $emp): void
    {
        [$run, $slip] = $this->slipFor((int) $id, (int) $emp);
        ob_start();
        $s = $slip;
        $pdf = true;
        require __DIR__ . '/../Views/payroll/payslip_body.php';
        $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:12px}table{width:100%;border-collapse:collapse}td,th{padding:5px;border-bottom:1px solid #ddd;text-align:left}td.r,th.r{text-align:right}h1{font-size:18px}</style></head><body>'
            . ob_get_clean() . '</body></html>';
        $dompdf = new Dompdf(['isRemoteEnabled' => false]);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();
        Audit::log('download_payslip', 'payslip', (int) $slip['id']);
        $dompdf->stream('payslip-' . $slip['emp_no'] . '-' . $run['period'] . '.pdf', ['Attachment' => true]);
        exit;
    }

    /** Employee's own approved payslips. */
    public function mine(): void
    {
        $emp = Auth::user()['employee_id'] ?? $this->abort(403, 'Your account is not linked to an employee record.');
        $rows = DB::all(
            "SELECT r.id AS run_id, r.period, p.net, p.gross FROM payslips p JOIN payroll_runs r ON r.id=p.run_id
             WHERE p.employee_id=? AND r.status IN ('approved','locked') ORDER BY r.period DESC",
            [$emp]
        );
        $this->view('payroll/mine', ['rows' => $rows, 'emp' => $emp]);
    }

    private function run(string $id): array
    {
        return DB::one('SELECT * FROM payroll_runs WHERE id=?', [(int) $id]) ?? $this->abort(404, 'Payroll run not found.');
    }

    /** Load a payslip enforcing who may see it: payroll managers always, the owner only after approval. */
    private function slipFor(int $runId, int $empId): array
    {
        $run = $this->run((string) $runId);
        $slip = DB::one(
            "SELECT p.*, e.emp_no, e.first_name, e.last_name, e.epf_no, e.bank_name, e.bank_account, d.name AS department, g.name AS designation
             FROM payslips p JOIN employees e ON e.id=p.employee_id
             LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN designations g ON g.id=e.designation_id
             WHERE p.run_id=? AND p.employee_id=?",
            [$runId, $empId]
        ) ?? $this->abort(404, 'Payslip not found.');
        $own = (int) (Auth::user()['employee_id'] ?? 0) === $empId;
        if (!can('payroll.manage') && !($own && $run['status'] !== 'draft')) {
            $this->abort(403, 'You cannot view this payslip.');
        }
        return [$run, $slip];
    }
}
