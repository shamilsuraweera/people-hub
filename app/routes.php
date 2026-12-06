<?php
declare(strict_types=1);

use App\Controllers\{AuthController, DashboardController, EmployeeController, LeaveController, NotificationController};

/** @var App\Core\Router $router */

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth']);

$router->get('/', [DashboardController::class, 'index'], ['auth']);

// Employees (static paths before {id} paths)
$router->get('/employees', [EmployeeController::class, 'index'], ['auth', 'can:employees.view']);
$router->get('/employees/create', [EmployeeController::class, 'create'], ['auth', 'can:employees.manage']);
$router->post('/employees', [EmployeeController::class, 'store'], ['auth', 'can:employees.manage']);
$router->get('/employees/export', [EmployeeController::class, 'export'], ['auth', 'can:employees.view']);
$router->get('/employees/import', [EmployeeController::class, 'importForm'], ['auth', 'can:employees.manage']);
$router->post('/employees/import', [EmployeeController::class, 'import'], ['auth', 'can:employees.manage']);
$router->get('/employees/import/template', [EmployeeController::class, 'importTemplate'], ['auth', 'can:employees.manage']);
$router->get('/employees/{id}', [EmployeeController::class, 'show'], ['auth']);
$router->get('/employees/{id}/edit', [EmployeeController::class, 'edit'], ['auth', 'can:employees.manage']);
$router->post('/employees/{id}', [EmployeeController::class, 'update'], ['auth', 'can:employees.manage']);

// Leave
$router->get('/leave', [LeaveController::class, 'index'], ['auth', 'can:leave.request']);
$router->get('/leave/new', [LeaveController::class, 'create'], ['auth', 'can:leave.request']);
$router->post('/leave', [LeaveController::class, 'store'], ['auth', 'can:leave.request']);
$router->get('/leave/approvals', [LeaveController::class, 'approvals'], ['auth']);
$router->post('/leave/{id}/cancel', [LeaveController::class, 'cancel'], ['auth', 'can:leave.request']);
$router->post('/leave/{id}/decide', [LeaveController::class, 'decide'], ['auth']);

// Notifications
$router->get('/notifications', [NotificationController::class, 'index'], ['auth']);
$router->post('/notifications/read', [NotificationController::class, 'readAll'], ['auth']);
$router->get('/notifications/{id}/open', [NotificationController::class, 'open'], ['auth']);
