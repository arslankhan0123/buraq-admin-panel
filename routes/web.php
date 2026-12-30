<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

// Company logo and favicon (Settings → Company details)
Route::get('brand/logo', [\App\Http\Controllers\BrandController::class, 'logo'])->name('brand.logo');
Route::get('brand/favicon', [\App\Http\Controllers\BrandController::class, 'favicon'])->name('brand.favicon');

// Public landing page
Route::get('/', HomeController::class)->name('home');

// Login / logout only. There is intentionally no register route.
Route::middleware('signed.out')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
});
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// Choosing a new password from the link in a reset email (sent from the employee profile page)
Route::get('/reset-password/{token}', [ResetPasswordController::class, 'show'])->name('password.reset');
Route::post('/reset-password', [ResetPasswordController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');

/*
| The panel. The master admin can do everything; other users only what their role
| allows (Roles). Each route below names the permission it needs.
*/
Route::prefix('admin')->name('admin.')->middleware(['auth', 'active'])->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

    // Users
    Route::resource('users', Admin\UserController::class)->only('index')->middleware('can:users.view');
    Route::resource('users', Admin\UserController::class)->only(['create', 'store'])->middleware('can:users.create');
    Route::resource('users', Admin\UserController::class)->only(['edit', 'update'])->middleware('can:users.edit');
    Route::resource('users', Admin\UserController::class)->only('destroy')->middleware('can:users.delete');

    // Employee profile: HR details, documents, policies, quiz results of one user
    Route::middleware('can:users.profile')->prefix('users/{user}/profile')->name('users.profile')->controller(Admin\EmployeeProfileController::class)->group(function () {
        Route::get('/', 'show');
        Route::put('tab/{tab}', 'saveTab')->name('.save');
        Route::post('bank/verify', 'verifyBank')->name('.bank.verify');
        Route::post('reset-link', 'sendReset')->middleware('throttle:6,1')->name('.reset-link');
        Route::post('certificates', 'storeCertificate')->name('.certificates.store');
        Route::get('certificates/{certificate}', 'certificateFile')->whereNumber('certificate')->name('.certificates.show');
        Route::put('certificates/{certificate}', 'reviewCertificate')->whereNumber('certificate')->name('.certificates.review');
        Route::delete('certificates/{certificate}', 'destroyCertificate')->whereNumber('certificate')->name('.certificates.destroy');
        Route::post('items', 'storeItem')->name('.items.store');
        Route::post('items/acknowledge', 'acknowledgeItems')->name('.items.acknowledge');
        Route::get('items/receipt', 'receipt')->name('.items.receipt');
        Route::put('items/{item}/return', 'returnItem')->whereNumber('item')->name('.items.return');
        Route::get('file/{field}', 'file')->name('.file');
        Route::post('payslips', 'storePaySlip')->name('.payslips.store');
        Route::get('payslips/{slip}', 'paySlip')->whereNumber('slip')->name('.payslips.show');
        Route::delete('payslips/{slip}', 'destroyPaySlip')->whereNumber('slip')->name('.payslips.destroy');
        Route::post('tax/{tax}', 'storeTax')->whereNumber('tax')->name('.tax.store');
        Route::get('tax/{tax}', 'tax')->whereNumber('tax')->name('.tax.show');
        Route::delete('tax/{tax}', 'destroyTax')->whereNumber('tax')->name('.tax.destroy');
        Route::get('tax-template/{tax}', 'taxTemplate')->whereNumber('tax')->name('.tax.template');
        Route::post('policies/{policy}/sign', 'sign')->whereNumber('policy')->name('.policies.sign');
        Route::delete('policies/{policy}/sign', 'unsign')->whereNumber('policy')->name('.policies.unsign');
        Route::post('attempts', 'storeAttempt')->name('.attempts.store');
        Route::delete('attempts/{attempt}', 'destroyAttempt')->whereNumber('attempt')->name('.attempts.destroy');
    });

    // Roles (named sets of permissions that users are given)
    Route::resource('roles', Admin\RoleController::class)->only('index')->middleware('can:roles.view');
    Route::resource('roles', Admin\RoleController::class)->only(['create', 'store'])->middleware('can:roles.create');
    Route::resource('roles', Admin\RoleController::class)->only(['edit', 'update'])->middleware('can:roles.edit');
    Route::resource('roles', Admin\RoleController::class)->only('destroy')->middleware('can:roles.delete');

    // Companies (create/edit/delete are registered before the {company} show route)
    Route::resource('companies', Admin\CompanyController::class)->only('index')->middleware('can:companies.view');
    Route::resource('companies', Admin\CompanyController::class)->only(['create', 'store'])->middleware('can:companies.create');
    Route::resource('companies', Admin\CompanyController::class)->only(['edit', 'update'])->middleware('can:companies.edit');
    Route::resource('companies', Admin\CompanyController::class)->only('destroy')->middleware('can:companies.delete');
    Route::resource('companies', Admin\CompanyController::class)->only('show')->middleware('can:companies.view');

    // Sites
    Route::resource('runsheets', Admin\RunsheetController::class)->only('index')->middleware('can:runsheets.view');
    Route::resource('runsheets', Admin\RunsheetController::class)->only(['create', 'store'])->middleware('can:runsheets.create');
    Route::resource('runsheets', Admin\RunsheetController::class)->only('show')->middleware('can:runsheets.view');
    Route::resource('runsheets', Admin\RunsheetController::class)->only(['edit', 'update'])->middleware('can:runsheets.edit');
    Route::resource('runsheets', Admin\RunsheetController::class)->only('destroy')->middleware('can:runsheets.delete');
    Route::middleware('can:attendance.view')->group(function () {
        Route::get('attendance', [Admin\AttendanceController::class, 'index'])->name('attendance.index');
        Route::get('attendance/{attendance}/image/{which}', [Admin\AttendanceController::class, 'image'])->whereIn('which', ['in', 'out'])->name('attendance.image');
    });
    Route::middleware('can:attendance.edit')->group(function () {
        Route::get('attendance/{attendance}/edit', [Admin\AttendanceController::class, 'edit'])->name('attendance.edit');
        Route::put('attendance/{attendance}', [Admin\AttendanceController::class, 'update'])->name('attendance.update');
    });
    Route::delete('attendance/{attendance}', [Admin\AttendanceController::class, 'destroy'])->middleware('can:attendance.delete')->name('attendance.destroy');

    Route::middleware('can:shifts.view')->group(function () {
        Route::get('crews/{crew}/shifts', [Admin\CrewShiftController::class, 'show'])->name('crews.shifts');
        Route::put('crews/{crew}/shifts', [Admin\CrewShiftController::class, 'update'])->name('crews.shifts.update');
    });
    Route::resource('crews', Admin\CrewController::class)->only('index')->middleware('can:crews.view');
    Route::resource('crews', Admin\CrewController::class)->only(['create', 'store'])->middleware('can:crews.create');
    Route::resource('crews', Admin\CrewController::class)->only('show')->middleware('can:crews.view');
    Route::resource('crews', Admin\CrewController::class)->only(['edit', 'update'])->middleware('can:crews.edit');
    Route::resource('crews', Admin\CrewController::class)->only('destroy')->middleware('can:crews.delete');
    Route::resource('sites', Admin\SiteController::class)->only('index')->middleware('can:sites.view');
    Route::resource('sites', Admin\SiteController::class)->only(['create', 'store'])->middleware('can:sites.create');
    Route::resource('sites', Admin\SiteController::class)->only(['edit', 'update'])->middleware('can:sites.edit');
    Route::resource('sites', Admin\SiteController::class)->only('destroy')->middleware('can:sites.delete');

    // Dynamic forms and reports. One controller serves both; the route default tells it which.
    // A report is either a form people fill in (like a form) or a data report (filters -> table).
    foreach (['forms' => 'form', 'reports' => 'report'] as $module => $type) {
        Route::prefix($module)->name("$module.")->group(function () use ($module, $type) {
            $c = Admin\BuilderController::class;
            $r = fn ($route) => $route->defaults('type', $type);

            $r(Route::get('/', [$c, 'index']))->middleware("can:$module.view")->name('index');
            $r(Route::get('create', [$c, 'create']))->middleware("can:$module.create")->name('create');
            $r(Route::post('/', [$c, 'store']))->middleware("can:$module.create")->name('store');
            $r(Route::get('{dynamic}/edit', [$c, 'edit']))->middleware("can:$module.edit")->whereNumber('dynamic')->name('edit');
            $r(Route::put('{dynamic}', [$c, 'update']))->middleware("can:$module.edit")->whereNumber('dynamic')->name('update');
            $r(Route::delete('{dynamic}', [$c, 'destroy']))->middleware("can:$module.delete")->whereNumber('dynamic')->name('destroy');

            $r(Route::post('{dynamic}/submit', [$c, 'submit']))->middleware("can:$module.fill")->whereNumber('dynamic')->name('submit');
            Route::middleware("can:$module.submissions")->group(function () use ($c, $r) {
                $r(Route::get('{dynamic}/submissions', [$c, 'submissions']))->whereNumber('dynamic')->name('submissions');
                $r(Route::get('{dynamic}/submissions/export', [$c, 'exportSubmissions']))->whereNumber('dynamic')->name('submissions.export');
                $r(Route::get('{dynamic}/submissions/pdf', [$c, 'pdfSubmissions']))->whereNumber('dynamic')->name('submissions.pdf');
                $r(Route::get('{dynamic}/submissions/{submission}/pdf', [$c, 'pdfSubmission']))->whereNumber(['dynamic', 'submission'])->name('submissions.pdf.one');
                $r(Route::get('{dynamic}/submissions/{submission}', [$c, 'showSubmission']))->whereNumber(['dynamic', 'submission'])->name('submissions.show');
                $r(Route::get('{dynamic}/submissions/{submission}/files/{key}', [$c, 'downloadFile']))->whereNumber(['dynamic', 'submission'])->name('submissions.file');
                $r(Route::post('{dynamic}/submissions/{submission}/review', [$c, 'review']))->whereNumber(['dynamic', 'submission'])->name('submissions.review');
                $r(Route::delete('{dynamic}/submissions/{submission}', [$c, 'destroySubmission']))->whereNumber(['dynamic', 'submission'])->name('submissions.destroy');
            });

            if ($type === 'report') {
                $r(Route::get('{dynamic}/export', [$c, 'export']))->middleware('can:reports.fill')->whereNumber('dynamic')->name('export');
                $r(Route::get('{dynamic}/pdf', [$c, 'pdf']))->middleware('can:reports.fill')->whereNumber('dynamic')->name('pdf');
            }

            $r(Route::get('{dynamic}', [$c, 'show']))->middleware("can:$module.fill")->whereNumber('dynamic')->name('show');
        });
    }

    // Live locations
    Route::middleware('can:locations.view')->prefix('locations')->name('locations.')->group(function () {
        Route::get('/', [Admin\LocationController::class, 'index'])->name('index');
        Route::get('data', [Admin\LocationController::class, 'data'])->name('data');
        Route::get('crews', [Admin\LocationController::class, 'crews'])->name('crews');
        Route::get('history', [Admin\LocationController::class, 'history'])->name('history');
        Route::get('history/data', [Admin\LocationController::class, 'historyData'])->name('history.data');
        Route::get('{user}/trail', [Admin\LocationController::class, 'trail'])->whereNumber('user')->name('trail');
    });

    // Own profile and password: every panel user
    Route::get('settings/profile', [Admin\SettingsController::class, 'profile'])->name('settings.profile');
    Route::put('settings/profile', [Admin\SettingsController::class, 'updateProfile'])->name('settings.profile.update');
    Route::put('settings/password', [Admin\SettingsController::class, 'updatePassword'])->name('settings.password');

    Route::middleware('can:settings.smtp')->group(function () {
        Route::get('settings/smtp', [Admin\SettingsController::class, 'smtp'])->name('settings.smtp');
        Route::put('settings/smtp', [Admin\SettingsController::class, 'updateSmtp'])->name('settings.smtp.update');
        Route::post('settings/smtp/test', [Admin\SettingsController::class, 'testSmtp'])->name('settings.smtp.test');
    });

    Route::middleware('can:settings.company')->group(function () {
        Route::get('settings/timezone', [Admin\SettingsController::class, 'timezone'])->name('settings.timezone');
        Route::put('settings/timezone', [Admin\SettingsController::class, 'updateTimezone'])->name('settings.timezone.update');
        Route::get('settings/company', [Admin\SettingsController::class, 'company'])->name('settings.company');
        Route::put('settings/company', [Admin\SettingsController::class, 'updateCompany'])->name('settings.company.update');
    });

    Route::middleware('can:settings.hr')->prefix('settings/hr')->name('settings.hr')->controller(Admin\HrDocumentsController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('policies', 'storePolicy')->name('.policies.store');
        Route::put('policies/{policy}/toggle', 'togglePolicy')->whereNumber('policy')->name('.policies.toggle');
        Route::delete('policies/{policy}', 'destroyPolicy')->whereNumber('policy')->name('.policies.destroy');
        Route::get('policies/{policy}/file', 'policyFile')->whereNumber('policy')->name('.policies.file');
        Route::post('templates', 'storeTemplate')->name('.templates.store');
        Route::delete('templates/{tax}', 'destroyTemplate')->whereNumber('tax')->name('.templates.destroy');
        Route::get('templates/{tax}/file', 'templateFile')->whereNumber('tax')->name('.templates.file');
    });

    Route::get('settings/profile-api', [Admin\ProfileApiController::class, 'index'])->middleware('can:settings.profile_api')->name('settings.profile-api');
    Route::put('settings/profile-api', [Admin\ProfileApiController::class, 'update'])->middleware('can:settings.profile_api')->name('settings.profile-api.update');
    Route::get('settings/profile-api/preview/{user}', [Admin\ProfileApiController::class, 'preview'])->middleware('can:settings.profile_api')->name('settings.profile-api.preview');

    Route::middleware('can:settings.maintenance')->group(function () {
        Route::get('settings/maintenance', [Admin\SettingsController::class, 'maintenance'])->name('settings.maintenance');
        Route::post('settings/maintenance/{command}', [Admin\SettingsController::class, 'runCommand'])->name('settings.maintenance.run');
    });
});
