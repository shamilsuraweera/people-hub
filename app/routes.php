<?php
declare(strict_types=1);

use App\Controllers\{AuthController, DashboardController, EmployeeController, LeaveController, NotificationController, AttendanceController, PayrollController, OnboardingController, ReportController, ApiController, TokenController, UserController, AccountController, AuditController, DocumentController, HolidayController, HealthController, MfaController};

/** @var App\Core\Router $router */

$router->get('/health', [HealthController::class, 'probe']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/login/mfa', [MfaController::class, 'showLogin']);
$router->post('/login/mfa', [MfaController::class, 'login']);
$router->get('/forgot', [AuthController::class, 'showForgot']);
$router->post('/forgot', [AuthController::class, 'forgot']);
$router->get('/reset/{token}', [AuthController::class, 'showReset']);
$router->post('/reset/{token}', [AuthController::class, 'reset']);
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
$router->post('/employees/{id}/documents', [DocumentController::class, 'upload'], ['auth', 'can:employees.manage']);
$router->post('/employees/{id}/components', [EmployeeController::class, 'addComponent'], ['auth', 'can:payroll.manage']);
$router->post('/employees/{id}/components/{cid}/delete', [EmployeeController::class, 'deleteComponent'], ['auth', 'can:payroll.manage']);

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

// Attendance
$router->get('/attendance', [AttendanceController::class, 'index'], ['auth']);
$router->post('/attendance/clock', [AttendanceController::class, 'clock'], ['auth']);
$router->get('/attendance/import', [AttendanceController::class, 'importForm'], ['auth', 'can:attendance.manage']);
$router->get('/attendance/employee/{id}', [AttendanceController::class, 'employee'], ['auth', 'can:attendance.view']);
$router->post('/attendance/employee/{id}', [AttendanceController::class, 'save'], ['auth', 'can:attendance.manage']);
$router->post('/attendance/{id}/delete', [AttendanceController::class, 'deleteRecord'], ['auth', 'can:attendance.manage']);
$router->post('/attendance/absence-query', [AttendanceController::class, 'raiseQuery'], ['auth']);
$router->post('/attendance/absence-query/{id}/resolve', [AttendanceController::class, 'resolveQuery'], ['auth', 'can:attendance.manage']);
$router->post('/attendance/import', [AttendanceController::class, 'import'], ['auth', 'can:attendance.manage']);

// Payroll
$router->get('/payroll', [PayrollController::class, 'index'], ['auth', 'can:payroll.manage']);
$router->post('/payroll', [PayrollController::class, 'generate'], ['auth', 'can:payroll.manage']);
$router->get('/payslips', [PayrollController::class, 'mine'], ['auth']);
$router->get('/payroll/{id}', [PayrollController::class, 'show'], ['auth', 'can:payroll.manage']);
$router->post('/payroll/{id}/approve', [PayrollController::class, 'approve'], ['auth', 'can:payroll.manage']);
$router->post('/payroll/{id}/absence-notice', [PayrollController::class, 'absenceNotice'], ['auth', 'can:payroll.manage']);
$router->post('/payroll/{id}/lock', [PayrollController::class, 'lock'], ['auth', 'can:payroll.manage']);
$router->get('/payroll/{id}/bank', [PayrollController::class, 'bankFile'], ['auth', 'can:payroll.manage']);
$router->get('/payroll/{id}/payslip/{emp}', [PayrollController::class, 'payslip'], ['auth']);
$router->get('/payroll/{id}/payslip/{emp}/pdf', [PayrollController::class, 'payslipPdf'], ['auth']);

// Onboarding
$router->get('/onboarding', [OnboardingController::class, 'index'], ['auth']);
$router->post('/onboarding/tasks/{id}/complete', [OnboardingController::class, 'complete'], ['auth']);
$router->post('/onboarding/start/{id}', [OnboardingController::class, 'start'], ['auth', 'can:onboarding.manage']);

// Reports
$router->get('/reports', [ReportController::class, 'index'], ['auth', 'can:reports.view']);
$router->get('/reports/{name}/export', [ReportController::class, 'export'], ['auth', 'can:reports.view']);

// API tokens (web UI)
$router->get('/tokens', [TokenController::class, 'index'], ['auth']);
$router->post('/tokens', [TokenController::class, 'create'], ['auth']);
$router->post('/tokens/{id}/revoke', [TokenController::class, 'revoke'], ['auth']);

// REST API v1 (bearer token, JSON)
$router->get('/api/v1/me', [ApiController::class, 'me'], ['api']);
$router->get('/api/v1/employees', [ApiController::class, 'employees'], ['api', 'can:employees.view']);
$router->get('/api/v1/employees/{id}', [ApiController::class, 'employee'], ['api']);
$router->get('/api/v1/leave/requests', [ApiController::class, 'leaveList'], ['api', 'can:leave.request']);
$router->post('/api/v1/leave/requests', [ApiController::class, 'leaveCreate'], ['api', 'can:leave.request']);
$router->get('/api/v1/attendance', [ApiController::class, 'attendance'], ['api']);

// Documents
$router->get('/documents/{id}/download', [DocumentController::class, 'download'], ['auth']);
$router->post('/documents/{id}/delete', [DocumentController::class, 'delete'], ['auth', 'can:employees.manage']);

// Account
$router->get('/account/password', [AccountController::class, 'passwordForm'], ['auth']);
$router->post('/account/password', [AccountController::class, 'changePassword'], ['auth']);
$router->get('/account/security', [MfaController::class, 'security'], ['auth']);
$router->post('/account/sessions/revoke-others', [MfaController::class, 'revokeOtherSessions'], ['auth']);
$router->post('/account/sessions/{id}/revoke', [MfaController::class, 'revokeSession'], ['auth']);
$router->post('/account/security/start', [MfaController::class, 'start'], ['auth']);
$router->post('/account/security/cancel', [MfaController::class, 'cancel'], ['auth']);
$router->post('/account/security/enable', [MfaController::class, 'enable'], ['auth']);
$router->post('/account/security/disable', [MfaController::class, 'disable'], ['auth']);
$router->post('/account/security/recovery', [MfaController::class, 'recovery'], ['auth']);
$router->post('/users/{id}/revoke-sessions', [UserController::class, 'revokeSessions'], ['auth', 'can:users.manage']);
$router->post('/users/{id}/reset-mfa', [UserController::class, 'resetMfa'], ['auth', 'can:users.manage']);
$router->get('/account/appearance', [AccountController::class, 'appearance'], ['auth']);
$router->post('/account/appearance', [AccountController::class, 'saveAppearance'], ['auth']);
$router->post('/account/pins', [AccountController::class, 'togglePin'], ['auth']);
$router->post('/account/email', [AccountController::class, 'emailPrefs'], ['auth']);

// User administration
$router->get('/users', [UserController::class, 'index'], ['auth', 'can:users.manage']);
$router->get('/users/new', [UserController::class, 'create'], ['auth', 'can:users.manage']);
$router->post('/users', [UserController::class, 'store'], ['auth', 'can:users.manage']);
$router->get('/users/{id}/edit', [UserController::class, 'edit'], ['auth', 'can:users.manage']);
$router->post('/users/{id}', [UserController::class, 'update'], ['auth', 'can:users.manage']);
$router->post('/users/{id}/reset-password', [UserController::class, 'resetPassword'], ['auth', 'can:users.manage']);

// Audit
$router->get('/admin/status', [HealthController::class, 'status'], ['auth', 'can:users.manage']);
$router->get('/audit', [AuditController::class, 'index'], ['auth', 'can:audit.view']);

// Holidays (calendar visible to everyone, edits need holidays.manage)
$router->get('/holidays', [HolidayController::class, 'index'], ['auth']);
$router->post('/holidays', [HolidayController::class, 'store'], ['auth', 'can:holidays.manage']);
$router->post('/holidays/import', [HolidayController::class, 'import'], ['auth', 'can:holidays.manage']);
$router->post('/holidays/{id}/delete', [HolidayController::class, 'delete'], ['auth', 'can:holidays.manage']);
