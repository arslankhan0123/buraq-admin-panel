<?php

use App\Http\Controllers\Api;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mobile API  (prefix: /api)
|--------------------------------------------------------------------------
| Bearer-token auth for the mobile app. A token belongs to one user.
*/

Route::name('api.')->group(function () {
    // Public documentation of this API
    Route::get('documentation', [Api\DocsController::class, 'index'])->name('docs');
    Route::get('documentation/postman', [Api\DocsController::class, 'postman'])->name('docs.postman');

    Route::post('login', [Api\AuthController::class, 'login'])->middleware('throttle:20,1')->name('login');

    Route::middleware(['api.token', 'throttle:120,1'])->group(function () {
        Route::post('logout', [Api\AuthController::class, 'logout'])->name('logout');

        Route::get('profile', [Api\ProfileController::class, 'show'])->name('profile');
        Route::put('profile', [Api\ProfileController::class, 'update'])->name('profile.update');
        Route::get('profile/form', [Api\EmployeeProfileController::class, 'show'])->name('profile.form');
        Route::post('profile/form', [Api\EmployeeProfileController::class, 'submit'])->name('profile.form.submit');
        Route::get('profile/files/{field}', [Api\EmployeeProfileController::class, 'file'])->where('field', '[a-z0-9_]+')->name('profile.file');
        Route::put('profile/password', [Api\ProfileController::class, 'password'])->name('profile.password');

        Route::get('companies', [Api\CompanyController::class, 'index'])->name('companies.index');
        Route::get('companies/{id}', [Api\CompanyController::class, 'show'])->whereNumber('id')->name('companies.show');

        Route::get('sites', [Api\SiteController::class, 'index'])->name('sites.index');
        Route::get('sites/{id}', [Api\SiteController::class, 'show'])->whereNumber('id')->name('sites.show');

        Route::get('forms', [Api\FormController::class, 'forms'])->name('forms.index');
        Route::get('forms/{id}', [Api\FormController::class, 'showForm'])->whereNumber('id')->name('forms.show');
        Route::post('forms/{id}/submissions', [Api\FormController::class, 'submit'])->whereNumber('id')->name('forms.submit');
        Route::get('forms/{id}/submissions', [Api\FormController::class, 'mySubmissions'])->whereNumber('id')->name('forms.submissions');
        Route::get('reports', [Api\FormController::class, 'reports'])->name('reports.index');
        Route::get('reports/{id}', [Api\FormController::class, 'showReport'])->whereNumber('id')->name('reports.show');
        Route::post('reports/{id}/submissions', [Api\FormController::class, 'submitReport'])->whereNumber('id')->name('reports.submit');
        Route::get('reports/{id}/submissions', [Api\FormController::class, 'myReportSubmissions'])->whereNumber('id')->name('reports.submissions');
        Route::get('reports/{id}/run', [Api\FormController::class, 'run'])->whereNumber('id')->name('reports.run');

        Route::get('shifts', [Api\ShiftController::class, 'index'])->name('shifts.index');
        Route::get('shifts/current', [Api\ShiftController::class, 'current'])->name('shifts.current');

        Route::post('attendance/clock-in', [Api\AttendanceController::class, 'clockIn'])->name('attendance.clock-in');
        Route::post('attendance/clock-out', [Api\AttendanceController::class, 'clockOut'])->name('attendance.clock-out');

        Route::post('location', [Api\LocationController::class, 'store'])->name('location.store');
        Route::post('location/batch', [Api\LocationController::class, 'batch'])->name('location.batch');
        Route::get('location/latest', [Api\LocationController::class, 'latest'])->name('location.latest');
    });
});
