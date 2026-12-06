<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Controller, DB};

final class DashboardController extends Controller
{
    public function index(): void
    {
        $stats = [
            'headcount' => (int) DB::value("SELECT COUNT(*) FROM employees WHERE status IN ('active','probation')"),
            'departments' => (int) DB::value('SELECT COUNT(*) FROM departments'),
            'probation' => (int) DB::value("SELECT COUNT(*) FROM employees WHERE status='probation'"),
            'new_30d' => (int) DB::value('SELECT COUNT(*) FROM employees WHERE hire_date >= (CURDATE() - INTERVAL 30 DAY)'),
        ];
        $byDept = DB::all(
            "SELECT d.name, COUNT(e.id) AS n FROM departments d
             LEFT JOIN employees e ON e.department_id=d.id AND e.status IN ('active','probation')
             GROUP BY d.id ORDER BY n DESC"
        );
        $this->view('dashboard/index', [
            'user' => Auth::user(),
            'stats' => $stats,
            'byDept' => $byDept,
            'showStats' => can('employees.view'),
            'holidays' => \App\Services\HolidayService::upcoming(3),
        ]);
    }
}
