<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

// Public landing page
Route::get('/', HomeController::class)->name('home');

// Login / logout only. There is intentionally no register route.
Route::middleware('signed.out')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
});
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

/*
| The panel. Admins can do everything; other users only what was granted to
| them (Users → permissions tab). Each route below names the permission it needs.
*/
Route::prefix('admin')->name('admin.')->middleware(['auth', 'active'])->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

    // Users
    Route::resource('users', Admin\UserController::class)->only('index')->middleware('can:users.view');
    Route::resource('users', Admin\UserController::class)->only(['create', 'store'])->middleware('can:users.create');
    Route::resource('users', Admin\UserController::class)->only(['edit', 'update'])->middleware('can:users.edit');
    Route::resource('users', Admin\UserController::class)->only('destroy')->middleware('can:users.delete');

    // Companies (create/edit/delete are registered before the {company} show route)
    Route::resource('companies', Admin\CompanyController::class)->only('index')->middleware('can:companies.view');
    Route::resource('companies', Admin\CompanyController::class)->only(['create', 'store'])->middleware('can:companies.create');
    Route::resource('companies', Admin\CompanyController::class)->only(['edit', 'update'])->middleware('can:companies.edit');
    Route::resource('companies', Admin\CompanyController::class)->only('destroy')->middleware('can:companies.delete');
    Route::resource('companies', Admin\CompanyController::class)->only('show')->middleware('can:companies.view');

    // Sites
    Route::resource('sites', Admin\SiteController::class)->only('index')->middleware('can:sites.view');
    Route::resource('sites', Admin\SiteController::class)->only(['create', 'store'])->middleware('can:sites.create');
    Route::resource('sites', Admin\SiteController::class)->only(['edit', 'update'])->middleware('can:sites.edit');
    Route::resource('sites', Admin\SiteController::class)->only('destroy')->middleware('can:sites.delete');

    // Dynamic forms and reports. The same controller serves both; the route default tells it which.
    foreach (['forms' => 'form', 'reports' => 'report'] as $module => $type) {
        $d = ['type' => $type];
        Route::prefix($module)->name("$module.")->group(function () use ($module, $d, $type) {
            $c = Admin\BuilderController::class;
            Route::get('/', [$c, 'index'])->defaults('type', $d['type'])->middleware("can:$module.view")->name('index');
            Route::get('create', [$c, 'create'])->defaults('type', $d['type'])->middleware("can:$module.create")->name('create');
            Route::post('/', [$c, 'store'])->defaults('type', $d['type'])->middleware("can:$module.create")->name('store');
            Route::get('{dynamic}/edit', [$c, 'edit'])->defaults('type', $d['type'])->middleware("can:$module.edit")->whereNumber('dynamic')->name('edit');
            Route::put('{dynamic}', [$c, 'update'])->defaults('type', $d['type'])->middleware("can:$module.edit")->whereNumber('dynamic')->name('update');
            Route::delete('{dynamic}', [$c, 'destroy'])->defaults('type', $d['type'])->middleware("can:$module.delete")->whereNumber('dynamic')->name('destroy');

            if ($type === 'form') {
                Route::post('{dynamic}/submit', [$c, 'submit'])->defaults('type', $d['type'])->middleware('can:forms.view')->whereNumber('dynamic')->name('submit');
                Route::middleware('can:forms.submissions')->group(function () use ($c, $d) {
                    Route::get('{dynamic}/submissions', [$c, 'submissions'])->defaults('type', $d['type'])->whereNumber('dynamic')->name('submissions');
                    Route::get('{dynamic}/submissions/export', [$c, 'exportSubmissions'])->defaults('type', $d['type'])->whereNumber('dynamic')->name('submissions.export');
                    Route::get('{dynamic}/submissions/{submission}', [$c, 'showSubmission'])->defaults('type', $d['type'])->whereNumber(['dynamic', 'submission'])->name('submissions.show');
                    Route::get('{dynamic}/submissions/{submission}/files/{key}', [$c, 'downloadFile'])->defaults('type', $d['type'])->whereNumber(['dynamic', 'submission'])->name('submissions.file');
                    Route::delete('{dynamic}/submissions/{submission}', [$c, 'destroySubmission'])->defaults('type', $d['type'])->whereNumber(['dynamic', 'submission'])->name('submissions.destroy');
                });
            } else {
                Route::get('{dynamic}/export', [$c, 'export'])->defaults('type', $d['type'])->middleware('can:reports.view')->whereNumber('dynamic')->name('export');
            }

            Route::get('{dynamic}', [$c, 'show'])->defaults('type', $d['type'])->middleware("can:$module.view")->whereNumber('dynamic')->name('show');
        });
    }

    // Live locations
    Route::middleware('can:locations.view')->prefix('locations')->name('locations.')->group(function () {
        Route::get('/', [Admin\LocationController::class, 'index'])->name('index');
        Route::get('data', [Admin\LocationController::class, 'data'])->name('data');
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
});
