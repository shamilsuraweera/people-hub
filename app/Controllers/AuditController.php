<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Controller, DB, Validator};

final class AuditController extends Controller
{
    public function index(): void
    {
        $where = ['1=1'];
        $p = [];
        foreach (['action' => 'a.action', 'entity' => 'a.entity'] as $f => $col) {
            if (($v = trim((string) ($_GET[$f] ?? ''))) !== '') { $where[] = "$col=?"; $p[] = $v; }
        }
        if (($uid = (int) ($_GET['user'] ?? 0)) > 0) { $where[] = 'a.user_id=?'; $p[] = $uid; }
        if (Validator::isDate((string) ($_GET['from'] ?? ''))) { $where[] = 'a.created_at >= ?'; $p[] = $_GET['from'] . ' 00:00:00'; }
        if (Validator::isDate((string) ($_GET['to'] ?? ''))) { $where[] = 'a.created_at <= ?'; $p[] = $_GET['to'] . ' 23:59:59'; }
        $w = implode(' AND ', $where);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = 25;
        $total = (int) DB::value("SELECT COUNT(*) FROM audit_log a WHERE $w", $p);
        $rows = DB::all(
            "SELECT a.*, u.name AS user_name FROM audit_log a LEFT JOIN users u ON u.id=a.user_id WHERE $w
             ORDER BY a.id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
            $p
        );
        $this->view('audit/index', [
            'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)),
            'actions' => array_column(DB::all('SELECT DISTINCT action FROM audit_log ORDER BY action'), 'action'),
            'entities' => array_column(DB::all('SELECT DISTINCT entity FROM audit_log ORDER BY entity'), 'entity'),
            'users' => DB::all('SELECT id,name FROM users ORDER BY name'),
        ]);
    }
}
