<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Audit, Controller};
use App\Services\ReportService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ReportController extends Controller
{
    public function index(): void
    {
        $this->view('reports/index', [
            'headcount' => ReportService::headcount(can('payroll.manage')),
            'movements' => ReportService::movements(),
            'attrition' => ReportService::attritionPercent(),
            'leave' => ReportService::leaveUtilisation((int) date('Y')),
            'payroll' => can('payroll.manage') ? ReportService::payrollCost() : null,
            'year' => (int) date('Y'),
        ]);
    }

    public function export(string $name): void
    {
        $data = match ($name) {
            'headcount' => ReportService::headcount(can('payroll.manage')),
            'movements' => ReportService::movements(),
            'leave' => ReportService::leaveUtilisation((int) date('Y')),
            'payroll' => can('payroll.manage') ? ReportService::payrollCost() : $this->abort(403, 'Payroll reports are restricted.'),
            'attendance' => ReportService::attendanceSummary(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($_GET['period'] ?? '')) ? $_GET['period'] : date('Y-m')),
            default => $this->abort(404, 'Unknown report.'),
        };
        $sheet = new Spreadsheet();
        $ws = $sheet->getActiveSheet()->setTitle(ucfirst($name));
        if ($data) {
            $ws->fromArray(array_map(fn($h) => ucwords(str_replace('_', ' ', $h)), array_keys($data[0])), null, 'A1');
            $ws->fromArray(array_map('array_values', $data), null, 'A2');
            $last = $ws->getHighestColumn();
            $ws->getStyle("A1:{$last}1")->getFont()->setBold(true);
            foreach (range('A', $last) as $c) {
                $ws->getColumnDimension($c)->setAutoSize(true);
            }
        }
        Audit::log('export', 'report', null, ['report' => $name]);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $name . '-' . date('Ymd') . '.xlsx"');
        (new Xlsx($sheet))->save('php://output');
        exit;
    }
}
