<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Tenant;
use Illuminate\Support\Facades\Route;

// Public landing page
Route::get('/', App\Http\Controllers\HomeController::class)->name('home');

// Login / logout only. There is intentionally no register route.
Route::middleware('signed.out')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
});
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// Master admin panel
Route::prefix('admin')->name('admin.')->middleware('master')->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

    Route::resource('tenants', Admin\TenantController::class);
    Route::post('tenants/{tenant}/renew', [Admin\TenantController::class, 'renew'])->name('tenants.renew');
    Route::post('tenants/{tenant}/toggle-status', [Admin\TenantController::class, 'toggleStatus'])->name('tenants.toggle');
    Route::post('tenants/{tenant}/resend', [Admin\TenantController::class, 'resendCredentials'])->name('tenants.resend');

    Route::resource('plans', Admin\PlanController::class)->except('show');

    Route::get('profile', [Admin\ProfileController::class, 'edit'])->name('profile');
    Route::put('profile', [Admin\ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [Admin\ProfileController::class, 'password'])->name('profile.password');
});

// Tenant panel (owner + tenant users)
Route::prefix('app')->name('tenant.')->group(function () {
    Route::get('subscription', [Tenant\SubscriptionController::class, 'show'])
        ->middleware('tenancy:allow-expired')->name('subscription');

    Route::middleware('tenancy')->group(function () {
        Route::get('/', [Tenant\DashboardController::class, 'index'])->name('dashboard');

        Route::middleware('tenant.can:manage-users')->group(function () {
            Route::resource('users', Tenant\UserController::class)->except('show');
        });

        Route::get('companies', [Tenant\CompanyController::class, 'index'])->name('companies.index');
        Route::get('sites', [Tenant\SiteController::class, 'index'])->name('sites.index');

        Route::middleware('tenant.can:manage-records')->group(function () {
            Route::resource('companies', Tenant\CompanyController::class)->except(['index', 'show']);
            Route::resource('sites', Tenant\SiteController::class)->except(['index', 'show']);
        });
        Route::get('companies/{company}', [Tenant\CompanyController::class, 'show'])->name('companies.show');

        Route::middleware('tenant.can:view-locations')->prefix('locations')->name('locations.')->group(function () {
            Route::get('/', [Tenant\LocationController::class, 'index'])->name('index');
            Route::get('data', [Tenant\LocationController::class, 'data'])->name('data');
            Route::get('{user}/trail', [Tenant\LocationController::class, 'trail'])->whereNumber('user')->name('trail');
        });

        Route::get('settings/profile', [Tenant\SettingsController::class, 'profile'])->name('settings.profile');
        Route::put('settings/profile', [Tenant\SettingsController::class, 'updateProfile'])->name('settings.profile.update');
        Route::put('settings/password', [Tenant\SettingsController::class, 'updatePassword'])->name('settings.password');

        Route::middleware('tenant.can:manage-settings')->group(function () {
            Route::get('settings/smtp', [Tenant\SettingsController::class, 'smtp'])->name('settings.smtp');
            Route::put('settings/smtp', [Tenant\SettingsController::class, 'updateSmtp'])->name('settings.smtp.update');
            Route::post('settings/smtp/test', [Tenant\SettingsController::class, 'testSmtp'])->name('settings.smtp.test');
        });
    });
});
