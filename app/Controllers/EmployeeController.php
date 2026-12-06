<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Audit, Auth, Controller, DB, Validator};
use App\Models\Employee;
use App\Services\{LeaveService, OnboardingService};

final class EmployeeController extends Controller
{
    private const RULES = [
        'emp_no' => 'required|max:20',
        'first_name' => 'required|max:80',
        'last_name' => 'required|max:80',
        'email' => 'required|email|max:160',
        'nic' => 'max:20',
        'phone' => 'max:30',
        'dob' => 'date',
        'gender' => 'in:male,female,other',
        'hire_date' => 'required|date',
        'status' => 'required|in:probation,active,resigned,terminated',
        'basic_salary' => 'required|numeric|min:0',
        'department_id' => 'int',
        'designation_id' => 'int',
        'manager_id' => 'int',
    ];
    private const FIELDS = ['emp_no', 'first_name', 'last_name', 'email', 'nic', 'phone', 'dob', 'gender', 'address',
        'department_id', 'designation_id', 'manager_id', 'hire_date', 'status', 'basic_salary', 'bank_name', 'bank_account', 'epf_no'];

    public function index(): void
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = 12;
        $res = Employee::search(
            trim((string) ($_GET['q'] ?? '')),
            (int) ($_GET['dept'] ?? 0),
            (string) ($_GET['status'] ?? ''),
            (string) ($_GET['sort'] ?? 'emp_no'),
            (string) ($_GET['dir'] ?? 'asc'),
            $page,
            $per
        );
        $data = ['rows' => $res['rows'], 'total' => $res['total'], 'page' => $page, 'pages' => max(1, (int) ceil($res['total'] / $per)),
                 'departments' => Employee::lookups()['departments']];
        if ($this->isAjax()) {
            $this->json([
                'html' => $this->partial('employees/_rows', $data),
                'total' => $res['total'], 'page' => $page, 'pages' => $data['pages'],
            ]);
        }
        $this->view('employees/index', $data);
    }

    public function show(string $id): void
    {
        $emp = Employee::find((int) $id) ?? $this->abort(404, 'Employee not found.');
        $own = Auth::user()['employee_id'] === $emp['id'];
        if (!$own && !can('employees.view')) {
            $this->abort(403, 'You can only view your own profile.');
        }
        $components = can('payroll.manage') ? DB::all('SELECT * FROM salary_components WHERE employee_id=? ORDER BY type, name', [$emp['id']]) : [];
        $canDocs = can('employees.manage') || $own;
        $documents = $canDocs ? DB::all('SELECT id,title,original_name,size,created_at FROM employee_documents WHERE employee_id=? ORDER BY id DESC', [$emp['id']]) : [];
        $this->view('employees/show', ['e' => $emp, 'showPay' => can('employees.manage') || $own, 'components' => $components, 'documents' => $documents, 'canDocs' => $canDocs]);
    }

    public function create(): void
    {
        $e = $_SESSION['old'] ?? ['emp_no' => Employee::nextEmpNo(), 'status' => 'probation', 'hire_date' => date('Y-m-d')];
        unset($_SESSION['old']);
        $this->view('employees/form', ['e' => $e, 'mode' => 'create', 'errors' => $this->takeErrors(), ...Employee::lookups()]);
    }

    public function store(): void
    {
        $data = $this->collect();
        $errors = $this->validate($data);
        if ($errors) {
            $this->fail($errors, '/employees/create');
        }
        $id = DB::transaction(function () use ($data) {
            $id = DB::insert('employees', $data);
            LeaveService::initBalances($id, $data['hire_date']);
            OnboardingService::start($id);
            return $id;
        });
        Audit::log('create', 'employee', $id, ['emp_no' => $data['emp_no']]);
        flash('success', 'Employee created.');
        $this->redirect("/employees/$id");
    }

    public function edit(string $id): void
    {
        $emp = Employee::find((int) $id) ?? $this->abort(404, 'Employee not found.');
        $this->view('employees/form', ['e' => $_SESSION['old'] ?? $emp, 'mode' => 'edit', 'errors' => $this->takeErrors(), ...Employee::lookups()]);
        unset($_SESSION['old']);
    }

    public function update(string $id): void
    {
        $emp = Employee::find((int) $id) ?? $this->abort(404, 'Employee not found.');
        $data = $this->collect();
        $errors = $this->validate($data, (int) $id);
        if ($errors) {
            $this->fail($errors, "/employees/$id/edit");
        }
        if ((int) ($data['manager_id'] ?? 0) === (int) $id) {
            $this->fail(['manager_id' => 'An employee cannot be their own manager.'], "/employees/$id/edit");
        }
        $data['exit_date'] = in_array($data['status'], ['resigned', 'terminated'], true) ? ($emp['exit_date'] ?? date('Y-m-d')) : null;
        $changes = array_diff_assoc(array_map('strval', $data), array_map('strval', array_intersect_key($emp, $data)));
        DB::update('employees', $data, 'id=?', [(int) $id]);
        Audit::log('update', 'employee', (int) $id, ['changed' => array_keys($changes)]);
        flash('success', 'Employee updated.');
        $this->redirect("/employees/$id");
    }

    public function addComponent(string $id): void
    {
        Employee::find((int) $id) ?? $this->abort(404, 'Employee not found.');
        $d = ['type' => $_POST['type'] ?? '', 'name' => trim((string) ($_POST['name'] ?? '')), 'amount' => $_POST['amount'] ?? ''];
        $errs = Validator::check($d, ['type' => 'required|in:allowance,deduction', 'name' => 'required|max:80', 'amount' => 'required|numeric|min:0']);
        if ($errs) {
            flash('error', implode(' ', $errs));
        } else {
            $cid = DB::insert('salary_components', ['employee_id' => (int) $id] + $d);
            Audit::log('add_component', 'employee', (int) $id, $d);
            flash('success', 'Pay component added.');
        }
        $this->redirect("/employees/$id");
    }

    public function deleteComponent(string $id, string $cid): void
    {
        DB::run('DELETE FROM salary_components WHERE id=? AND employee_id=?', [(int) $cid, (int) $id]);
        Audit::log('delete_component', 'employee', (int) $id, ['component' => (int) $cid]);
        flash('success', 'Pay component removed.');
        $this->redirect("/employees/$id");
    }

    public function export(): void
    {
        $rows = DB::all(
            "SELECT e.emp_no, e.first_name, e.last_name, e.email, e.nic, e.phone, d.name AS department, g.name AS designation,
                    e.hire_date, e.status" . (can('employees.manage') ? ', e.basic_salary' : '') . "
             FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN designations g ON g.id=e.designation_id
             ORDER BY e.emp_no"
        );
        Audit::log('export', 'employee', null, ['rows' => count($rows)]);
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="employees-' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, array_keys($rows[0] ?? ['emp_no' => '']), ',', '"', '');
        foreach ($rows as $r) {
            fputcsv($out, array_map([$this, 'csvSafe'], $r), ',', '"', '');
        }
        exit;
    }

    public function importTemplate(): void
    {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="employee-import-template.csv"');
        echo "emp_no,first_name,last_name,email,nic,phone,department,designation,hire_date,basic_salary\n";
        echo "E100,Sample,Person,sample.person@example.com,901234567V,0771234567,Finance,Executive,2026-01-15,75000\n";
        exit;
    }

    public function importForm(): void
    {
        $this->view('employees/import', ['report' => $_SESSION['import_report'] ?? null]);
        unset($_SESSION['import_report']);
    }

    public function import(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2_000_000 || strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'csv') {
            flash('error', 'Upload a .csv file up to 2 MB.');
            $this->redirect('/employees/import');
        }
        $h = fopen($f['tmp_name'], 'r');
        $header = array_map(fn($c) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c))), fgetcsv($h, null, ',', '"', '') ?: []);
        $required = ['emp_no', 'first_name', 'last_name', 'email', 'hire_date', 'basic_salary'];
        if (array_diff($required, $header)) {
            flash('error', 'Missing required columns: ' . implode(', ', array_diff($required, $header)));
            $this->redirect('/employees/import');
        }
        $imported = 0;
        $errors = [];
        $line = 1;
        $seenNo = $seenEmail = [];
        while (($cols = fgetcsv($h, null, ',', '"', '')) !== false) {
            $line++;
            if ($cols === [null] || count($cols) < count($header)) {
                if ($cols !== [null]) { $errors[] = ['line' => $line, 'msg' => 'Wrong number of columns.']; }
                continue;
            }
            $row = array_combine($header, array_map('trim', array_slice($cols, 0, count($header))));
            $row['status'] = 'active';
            $errs = Validator::check($row, [
                'emp_no' => 'required|max:20', 'first_name' => 'required|max:80', 'last_name' => 'required|max:80',
                'email' => 'required|email|max:160', 'hire_date' => 'required|date', 'basic_salary' => 'required|numeric|min:0',
                'phone' => 'max:30', 'nic' => 'max:20',
            ]);
            $no = strtoupper($row['emp_no'] ?? '');
            $mail = strtolower($row['email'] ?? '');
            if (!$errs && (isset($seenNo[$no]) || DB::value('SELECT 1 FROM employees WHERE emp_no=?', [$no]))) { $errs['emp_no'] = "Employee number $no already exists."; }
            if (!$errs && (isset($seenEmail[$mail]) || DB::value('SELECT 1 FROM employees WHERE email=?', [$mail]))) { $errs['email'] = "Email $mail already exists."; }
            if ($errs) {
                $errors[] = ['line' => $line, 'msg' => implode(' ', $errs)];
                continue;
            }
            $seenNo[$no] = $seenEmail[$mail] = true;
            DB::transaction(function () use ($row, $no, $mail, &$imported) {
                $id = DB::insert('employees', [
                    'emp_no' => $no, 'first_name' => $row['first_name'], 'last_name' => $row['last_name'], 'email' => $mail,
                    'nic' => ($row['nic'] ?? '') ?: null, 'phone' => ($row['phone'] ?? '') ?: null,
                    'department_id' => $this->lookupId('departments', $row['department'] ?? ''),
                    'designation_id' => $this->lookupId('designations', $row['designation'] ?? ''),
                    'hire_date' => $row['hire_date'], 'basic_salary' => $row['basic_salary'], 'status' => 'active',
                ]);
                LeaveService::initBalances($id, $row['hire_date']);
                $imported++;
            });
        }
        fclose($h);
        Audit::log('import', 'employee', null, ['imported' => $imported, 'rejected' => count($errors)]);
        $_SESSION['import_report'] = ['imported' => $imported, 'errors' => $errors];
        $this->redirect('/employees/import');
    }

    // ---- helpers -------------------------------------------------------------

    private function collect(): array
    {
        $d = [];
        foreach (self::FIELDS as $f) {
            $v = isset($_POST[$f]) ? trim((string) $_POST[$f]) : '';
            $d[$f] = $v === '' ? null : $v;
        }
        $d['emp_no'] = strtoupper((string) $d['emp_no']);
        $d['email'] = strtolower((string) $d['email']);
        return $d;
    }

    private function validate(array $d, ?int $id = null): array
    {
        $errors = Validator::check($d, self::RULES);
        if (!isset($errors['emp_no']) && DB::value('SELECT 1 FROM employees WHERE emp_no=? AND id<>?', [$d['emp_no'], $id ?? 0])) {
            $errors['emp_no'] = 'Employee number already in use.';
        }
        if (!isset($errors['email']) && DB::value('SELECT 1 FROM employees WHERE email=? AND id<>?', [$d['email'], $id ?? 0])) {
            $errors['email'] = 'Email already in use.';
        }
        return $errors;
    }

    private function fail(array $errors, string $back): never
    {
        $_SESSION['errors'] = $errors;
        $_SESSION['old'] = $_POST;
        $this->redirect($back);
    }

    private function takeErrors(): array
    {
        $e = $_SESSION['errors'] ?? [];
        unset($_SESSION['errors']);
        return $e;
    }

    private function lookupId(string $table, string $name): ?int
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $id = DB::value("SELECT id FROM `$table` WHERE name=?", [$name]);
        return $id ? (int) $id : DB::insert($table, ['name' => $name]);
    }

    /** Neutralise spreadsheet formula injection in CSV exports. */
    private function csvSafe(mixed $v): string
    {
        $s = (string) $v;
        return $s !== '' && strpbrk($s[0], '=+-@') !== false && !is_numeric($s) ? "'" . $s : $s;
    }

    private function partial(string $view, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require __DIR__ . '/../Views/' . $view . '.php';
        return (string) ob_get_clean();
    }
}
