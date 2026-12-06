<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Audit, Auth, Controller, DB};
use App\Services\DocumentService;

final class DocumentController extends Controller
{
    public function upload(string $id): void
    {
        DB::value('SELECT 1 FROM employees WHERE id=?', [(int) $id]) ?: $this->abort(404, 'Employee not found.');
        $res = DocumentService::store((int) $id, (string) ($_POST['title'] ?? ''), $_FILES['file'] ?? [], Auth::id());
        flash(isset($res['error']) ? 'error' : 'success', $res['error'] ?? 'Document uploaded.');
        $this->redirect("/employees/$id");
    }

    public function download(string $id): void
    {
        $d = DB::one('SELECT * FROM employee_documents WHERE id=?', [(int) $id]) ?? $this->abort(404, 'Document not found.');
        $own = (int) (Auth::user()['employee_id'] ?? 0) === (int) $d['employee_id'];
        if (!$own && !can('employees.manage')) {
            $this->abort(403, 'You cannot view this document.');
        }
        $path = DocumentService::dir() . '/' . $d['stored_name'];
        if (!preg_match('/^[a-f0-9]{32}$/', $d['stored_name']) || !is_file($path)) {
            $this->abort(404, 'The file is missing from storage.');
        }
        Audit::log('download', 'employee_document', (int) $d['id']);
        header('Content-Type: ' . $d['mime']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $d['original_name']) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    public function delete(string $id): void
    {
        $d = DB::one('SELECT employee_id FROM employee_documents WHERE id=?', [(int) $id]) ?? $this->abort(404, 'Document not found.');
        DocumentService::delete((int) $id);
        flash('success', 'Document deleted.');
        $this->redirect('/employees/' . (int) $d['employee_id']);
    }
}
