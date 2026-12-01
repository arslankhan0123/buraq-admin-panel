<?php

use App\Http\Controllers\Api;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mobile API  (prefix: /api)
|--------------------------------------------------------------------------
| Bearer-token auth. Every token is bound to one tenant, so a request can
| only ever reach the database of the tenant the user belongs to.
*/

Route::name('api.')->group(function () {
    Route::post('login', [Api\AuthController::class, 'login'])->middleware('throttle:20,1')->name('login');

    Route::middleware(['api.token', 'throttle:120,1'])->group(function () {
        Route::post('logout', [Api\AuthController::class, 'logout'])->name('logout');

        Route::get('profile', [Api\ProfileController::class, 'show'])->name('profile');
        Route::put('profile', [Api\ProfileController::class, 'update'])->name('profile.update');
        Route::put('profile/password', [Api\ProfileController::class, 'password'])->name('profile.password');

        Route::get('companies', [Api\CompanyController::class, 'index'])->name('companies.index');
        Route::get('companies/{id}', [Api\CompanyController::class, 'show'])->whereNumber('id')->name('companies.show');

        Route::get('sites', [Api\SiteController::class, 'index'])->name('sites.index');
        Route::get('sites/{id}', [Api\SiteController::class, 'show'])->whereNumber('id')->name('sites.show');

        Route::post('location', [Api\LocationController::class, 'store'])->name('location.store');
        Route::post('location/batch', [Api\LocationController::class, 'batch'])->name('location.batch');
        Route::get('location/latest', [Api\LocationController::class, 'latest'])->name('location.latest');
    });
});
