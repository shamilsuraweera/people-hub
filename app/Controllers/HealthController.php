<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\HealthService;

final class HealthController extends Controller
{
    /** Public liveness/readiness probe: no session, no detail, 200 or 503. */
    public function probe(): void
    {
        header('Cache-Control: no-store');
        $r = HealthService::critical();
        $this->json(['status' => $r['status'] === 'fail' ? 'fail' : 'ok'], $r['status'] === 'fail' ? 503 : 200);
    }

    public function status(): void
    {
        $this->view('admin/status', ['report' => HealthService::all()]);
    }
}
