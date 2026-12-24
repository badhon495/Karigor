<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BlockController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DayOffController;
use App\Http\Controllers\Admin\MechanicController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\VisitController;
use App\Http\Middleware\AdminMiddleware;
use Illuminate\Support\Facades\Route;

// Longer numbers do not fit the database's id column.
Route::pattern('id', '[0-9]{1,18}');

// Public routes
Route::get('/', [AppointmentController::class, 'landing']);
Route::get('/book-appointment', [AppointmentController::class, 'create']);
Route::post('/book-appointment', [AppointmentController::class, 'store'])->middleware('throttle:20,1,book');
Route::view('/track', 'track.index');
Route::post('/track', [TrackingController::class, 'search'])->middleware('throttle:20,1,track');
Route::get('/contact-admin', [ContactController::class, 'create']);
Route::post('/contact-admin', [ContactController::class, 'store'])->middleware('throttle:20,1,contact');
Route::get('/api/available-mechanics', [AppointmentController::class, 'availableMechanics']);

Route::get('/mechanic-photo/{id}', [AppointmentController::class, 'photo']);

// One booking: details, invoice and calendar file. The signature stands in for a login.
Route::middleware('signed:relative')->where(['ids' => '[0-9]{1,18}(,[0-9]{1,18}){0,7}'])->group(function () {
    Route::get('/visit/{ids}', [VisitController::class, 'show'])->name('visit');
    Route::get('/visit/{ids}/calendar.ics', [VisitController::class, 'calendar'])->name('visit.calendar');
});
// Changes need a login, and the booking must belong to that account.
Route::middleware('auth')->group(function () {
    Route::get('/appointment/{id}/change', [VisitController::class, 'edit'])->name('appointment.change');
    Route::put('/appointment/{id}/change', [VisitController::class, 'update'])->middleware('throttle:20,1,change');
});

// Customer accounts (optional: booking works without one)
Route::prefix('account')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::view('/login', 'account.login')->name('login');
        Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:5,1,customer-login');
        Route::view('/register', 'account.register');
        Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:5,1,register');
        Route::view('/forgot-password', 'account.forgot')->name('password.request');
        Route::post('/forgot-password', [AccountController::class, 'sendResetLink'])->middleware('throttle:5,1,forgot');
        Route::get('/reset-password/{token}', fn (string $token) => view('account.reset', compact('token')))->name('password.reset');
        Route::post('/reset-password', [AccountController::class, 'resetPassword'])->middleware('throttle:5,1,reset');
    });
    Route::middleware('auth')->group(function () {
        Route::get('/', [AccountController::class, 'index']);
        Route::get('/details', [AccountController::class, 'details']);
        Route::put('/details', [AccountController::class, 'saveDetails']);
        Route::delete('/appointments', [AccountController::class, 'cancel']);
        Route::post('/logout', [AccountController::class, 'logout']);
    });
});

// Admin login/logout (public)
Route::redirect('/admin', '/admin/dashboard');
Route::view('/admin/login', 'admin.login')->name('admin.login');
Route::post('/admin/login', [AuthController::class, 'login'])->middleware('throttle:5,1,login');
Route::post('/admin/logout', [AuthController::class, 'logout'])->name('admin.logout');

// Admin-only protected routes
Route::middleware([AdminMiddleware::class])->prefix('admin')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('admin.dashboard');
    Route::put('/update-appointment/{id}', [DashboardController::class, 'update']);
    Route::delete('/delete-appointment/{id}', [DashboardController::class, 'delete']);

    Route::put('/update-job/{id}', [DashboardController::class, 'updateJob']);
    Route::get('/visit/{id}', [DashboardController::class, 'visit']);
    Route::get('/car/{id}', [DashboardController::class, 'car']);

    Route::post('/days-off', [DayOffController::class, 'store']);
    Route::delete('/days-off/{id}', [DayOffController::class, 'destroy']);

    Route::get('/block/{id}', [BlockController::class, 'show']);
    Route::post('/block/{id}', [BlockController::class, 'store']);
    Route::delete('/block/{id}', [BlockController::class, 'destroy']);

    Route::put('/resolve-issue/{id}', [DashboardController::class, 'resolveIssue']);

    Route::post('/add-mechanic', [MechanicController::class, 'store']);
    Route::put('/update-mechanic/{id}', [MechanicController::class, 'update']);
    Route::get('/mechanic/{id}', [MechanicController::class, 'edit']);
    Route::put('/mechanic/{id}', [MechanicController::class, 'save']);
    Route::delete('/delete-mechanic/{id}', [MechanicController::class, 'destroy']);

    Route::view('/profile', 'admin.profile');
    Route::put('/header', [AdminController::class, 'header']);
    Route::put('/password', [AdminController::class, 'password'])->middleware('throttle:5,1,admin-password');
    Route::post('/add-admin', [AdminController::class, 'store']);
    Route::delete('/delete-admin/{id}', [AdminController::class, 'destroy']);
});

// Runs the web middleware, so the not-found page knows who is logged in.
Route::fallback(fn () => abort(404));
