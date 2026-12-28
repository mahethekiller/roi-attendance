<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EmployeeSyncController;
use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\ManualAttendanceController;
use App\Http\Controllers\Admin\SyncLogController;
use App\Http\Controllers\Admin\ApiTokenController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ApiDocsController;
use App\Http\Controllers\Admin\ApiLogController;
use App\Http\Controllers\Admin\AttendanceOverrideController;
use App\Http\Controllers\Admin\AttendanceSyncController;
use App\Http\Controllers\Admin\OtherCompanyAttendanceController;
use App\Http\Controllers\Admin\GreythrPushLogController;
use App\Http\Controllers\Admin\CompanyController;

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard');

    // Companies
    Route::get('/companies', [CompanyController::class, 'index'])->middleware('permission:companies.view')->name('companies.index');
    Route::get('/companies/create', [CompanyController::class, 'create'])->middleware('permission:companies.create')->name('companies.create');
    Route::post('/companies', [CompanyController::class, 'store'])->middleware('permission:companies.create')->name('companies.store');
    Route::get('/companies/{company}/edit', [CompanyController::class, 'edit'])->middleware('permission:companies.edit')->name('companies.edit');
    Route::match(['put', 'patch'], '/companies/{company}', [CompanyController::class, 'update'])->middleware('permission:companies.edit')->name('companies.update');
    Route::delete('/companies/{company}/employees', [CompanyController::class, 'destroyEmployees'])->middleware('permission:employees.delete')->name('companies.employees.destroy');
    Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->middleware('permission:companies.delete')->name('companies.destroy');

    // Employees
    Route::middleware('permission:employees.import')->group(function () {
        Route::get('/employees/sample-csv', [EmployeeController::class, 'downloadSampleCsv'])->name('employees.sample-csv');
        Route::post('/employees/import', [EmployeeController::class, 'importCsv'])->name('employees.import');
        Route::get('/employees/sync', [EmployeeSyncController::class, 'index'])->name('employees.sync');
        Route::post('/employees/sync', [EmployeeSyncController::class, 'sync'])->name('employees.sync.store');
    });

    Route::get('/employees', [EmployeeController::class, 'index'])->middleware('permission:employees.view')->name('employees.index');
    Route::get('/employees/create', [EmployeeController::class, 'create'])->middleware('permission:employees.create')->name('employees.create');
    Route::post('/employees', [EmployeeController::class, 'store'])->middleware('permission:employees.create')->name('employees.store');
    Route::delete('/employees/bulk-destroy', [EmployeeController::class, 'bulkDestroy'])->middleware('permission:employees.delete')->name('employees.bulk-destroy');
    Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->middleware('permission:employees.view')->name('employees.show');
    Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])->middleware('permission:employees.edit')->name('employees.edit');
    Route::match(['put', 'patch'], '/employees/{employee}', [EmployeeController::class, 'update'])->middleware('permission:employees.edit')->name('employees.update');
    Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->middleware('permission:employees.delete')->name('employees.destroy');

    // Attendances
    Route::get('/attendances', [AttendanceController::class, 'index'])->middleware('permission:attendances.view')->name('attendances.index');
    Route::post('/attendances/sync', [AttendanceController::class, 'sync'])->middleware('permission:attendances.sync')->name('attendances.sync');

    // Manual Attendance Entry (Super Admin Only)
    Route::middleware('role:super-admin')->prefix('attendances/manual')->name('attendances.manual.')->group(function () {
        Route::get('/', [ManualAttendanceController::class, 'create'])->name('create');
        Route::post('/', [ManualAttendanceController::class, 'store'])->name('store');
        Route::post('/push', [ManualAttendanceController::class, 'pushToServer'])->name('push');
    });

    // Other Companies Attendance
    Route::middleware('permission:other_attendances.view')->group(function () {
        Route::get('/other-attendances', [OtherCompanyAttendanceController::class, 'index'])->name('other-attendances.index');
        Route::post('/other-attendances/sync', [OtherCompanyAttendanceController::class, 'sync'])->name('other-attendances.sync');
    });

    // Biometric 9-Hour Auto-Sync Module (Super Admin Only)
    Route::middleware('role:super-admin')->prefix('attendance-sync')->name('attendance-sync.')->group(function () {
        Route::get('/', [AttendanceSyncController::class, 'index'])->name('index');
        Route::get('/punches', [AttendanceSyncController::class, 'fetchPunches'])->name('punches');
        Route::post('/sync', [AttendanceSyncController::class, 'syncPunch'])->name('sync');
        Route::post('/bulk-sync', [AttendanceSyncController::class, 'bulkSync'])->name('bulk-sync');
        Route::post('/sync-db-rule', [AttendanceSyncController::class, 'syncWithDbRule'])->name('sync-db-rule');
        Route::post('/bulk-sync-db-rule', [AttendanceSyncController::class, 'bulkSyncWithDbRule'])->name('bulk-sync-db-rule');
        Route::post('/push-local-to-api', [AttendanceSyncController::class, 'pushLocalDbToApi'])->name('push-local-to-api');
        Route::post('/save-local-attendance', [AttendanceSyncController::class, 'saveLocalAttendance'])->name('save-local-attendance');
    });

    // Sync History Logs
    Route::get('/sync-logs', [SyncLogController::class, 'index'])->middleware('permission:sync-logs.view')->name('sync-logs.index');
    Route::post('/sync-logs/clear', [SyncLogController::class, 'clear'])->middleware('permission:sync-logs.clear')->name('sync-logs.clear');

    // greytHR Push Logs & Manual Trigger
    Route::middleware('permission:greythr_logs.view')->group(function () {
        Route::get('/greythr-logs', [GreythrPushLogController::class, 'index'])->name('greythr-logs.index');
        Route::post('/greythr-logs/push', [GreythrPushLogController::class, 'pushNow'])->middleware('permission:greythr_logs.push')->name('greythr-logs.push');
        Route::post('/greythr-logs/clear', [GreythrPushLogController::class, 'clear'])->middleware('permission:greythr_logs.clear')->name('greythr-logs.clear');
    });

    // Attendance Overrides Management (Super Admin)
    Route::middleware('permission:attendance.overrides.manage')->group(function () {
        Route::get('/attendance-overrides', [AttendanceOverrideController::class, 'index'])->name('attendance-overrides.index');
        Route::get('/attendance-overrides/create', [AttendanceOverrideController::class, 'create'])->name('attendance-overrides.create');
        Route::post('/attendance-overrides', [AttendanceOverrideController::class, 'store'])->name('attendance-overrides.store');
        Route::get('/attendance-overrides/{attendanceOverride}/edit', [AttendanceOverrideController::class, 'edit'])->name('attendance-overrides.edit');
        Route::match(['put', 'patch'], '/attendance-overrides/{attendanceOverride}', [AttendanceOverrideController::class, 'update'])->name('attendance-overrides.update');
        Route::patch('/attendance-overrides/{attendanceOverride}/toggle', [AttendanceOverrideController::class, 'toggle'])->name('attendance-overrides.toggle');
        Route::delete('/attendance-overrides/{attendanceOverride}', [AttendanceOverrideController::class, 'destroy'])->name('attendance-overrides.destroy');
    });

    // API Token Management
    Route::middleware('permission:api.tokens.manage')->group(function () {
        Route::get('/api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
        Route::post('/api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
        Route::delete('/api-tokens/{id}', [ApiTokenController::class, 'destroy'])->name('api-tokens.destroy');
    });

    // API Documentation & TXT Export
    Route::middleware('permission:api.docs.view')->group(function () {
        Route::get('/api-docs', [ApiDocsController::class, 'index'])->name('api-docs.index');
        Route::get('/api-docs/export-txt', [ApiDocsController::class, 'exportTxt'])->name('api-docs.export-txt');
        Route::get('/api-docs/export/{endpoint}', [ApiDocsController::class, 'exportEndpointTxt'])->name('api-docs.export-endpoint');
    });

    // API Request Audit Logs
    Route::get('/api-logs', [ApiLogController::class, 'index'])->middleware('permission:api.logs.view')->name('api-logs.index');

    // User Management (Super Admin Only)
    Route::middleware('role:super-admin')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::match(['put', 'patch'], '/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });
});

// External Cron Webhook Endpoint (Rate-limited to 10 req/min)
Route::match(['GET', 'POST'], '/cron/sync-attendance', [AttendanceController::class, 'cronWebhook'])
    ->middleware('throttle:10,1')
    ->name('cron.sync-attendance');

// External greytHR Push Cron Webhook Endpoint (Rate-limited to 30 req/min)
Route::match(['GET', 'POST'], '/cron/push-greythr', [GreythrPushLogController::class, 'cronWebhook'])
    ->middleware('throttle:30,1')
    ->name('cron.push-greythr');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

