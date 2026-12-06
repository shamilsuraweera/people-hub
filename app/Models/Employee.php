<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\DB;

final class Employee
{
    public const SORTABLE = ['emp_no' => 'e.emp_no', 'name' => 'e.first_name', 'hire_date' => 'e.hire_date', 'status' => 'e.status'];

    /** @return array{rows:array,total:int} */
    public static function search(string $q, int $dept, string $status, string $sort, string $dir, int $page, int $per = 12): array
    {
        $where = ['1=1'];
        $p = [];
        if ($q !== '') {
            $where[] = '(e.first_name LIKE ? OR e.last_name LIKE ? OR e.emp_no LIKE ? OR e.email LIKE ? OR CONCAT(e.first_name," ",e.last_name) LIKE ?)';
            array_push($p, ...array_fill(0, 5, "%$q%"));
        }
        if ($dept > 0) { $where[] = 'e.department_id=?'; $p[] = $dept; }
        if (in_array($status, ['probation', 'active', 'resigned', 'terminated'], true)) { $where[] = 'e.status=?'; $p[] = $status; }
        $w = implode(' AND ', $where);
        $orderCol = self::SORTABLE[$sort] ?? 'e.emp_no';
        $orderDir = strtolower($dir) === 'desc' ? 'DESC' : 'ASC';
        $offset = max(0, ($page - 1) * $per);

        $total = (int) DB::value("SELECT COUNT(*) FROM employees e WHERE $w", $p);
        $rows = DB::all(
            "SELECT e.*, d.name AS department, g.name AS designation
             FROM employees e
             LEFT JOIN departments d ON d.id=e.department_id
             LEFT JOIN designations g ON g.id=e.designation_id
             WHERE $w ORDER BY $orderCol $orderDir LIMIT $per OFFSET $offset",
            $p
        );
        return ['rows' => $rows, 'total' => $total];
    }

    public static function find(int $id): ?array
    {
        return DB::one(
            'SELECT e.*, d.name AS department, g.name AS designation,
                    CONCAT(m.first_name," ",m.last_name) AS manager_name
             FROM employees e
             LEFT JOIN departments d ON d.id=e.department_id
             LEFT JOIN designations g ON g.id=e.designation_id
             LEFT JOIN employees m ON m.id=e.manager_id
             WHERE e.id=?',
            [$id]
        );
    }

    public static function lookups(): array
    {
        return [
            'departments' => DB::all('SELECT id,name FROM departments ORDER BY name'),
            'designations' => DB::all('SELECT id,name FROM designations ORDER BY name'),
            'managers' => DB::all("SELECT id, CONCAT(first_name,' ',last_name,' (',emp_no,')') AS name FROM employees WHERE status IN ('active','probation') ORDER BY first_name"),
        ];
    }

    public static function nextEmpNo(): string
    {
        $max = (int) DB::value("SELECT MAX(CAST(SUBSTRING(emp_no,2) AS UNSIGNED)) FROM employees WHERE emp_no REGEXP '^E[0-9]+$'");
        return sprintf('E%03d', $max + 1);
    }
}
