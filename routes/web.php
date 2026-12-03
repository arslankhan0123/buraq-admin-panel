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
