<?php

use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\TaskStatusController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskMediaController;
use App\Http\Controllers\WorkLogController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/offline', [PwaController::class, 'offline'])->name('offline');

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/logs', [WorkLogController::class, 'index'])->name('work-logs.index');
    Route::post('/logs', [WorkLogController::class, 'store'])->name('work-logs.store');
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance/clock-in', [AttendanceController::class, 'clockIn'])->name('attendance.clock-in');
    Route::post('/attendance/clock-out', [AttendanceController::class, 'clockOut'])->name('attendance.clock-out');

    Route::post('/tasks', [TaskController::class, 'store'])->middleware('can:manage-tasks')->name('tasks.store');
    Route::put('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->middleware('can:manage-tasks')->name('tasks.destroy');
    Route::post('/tasks/{task:uuid}/media', [TaskMediaController::class, 'store'])->name('tasks.media.store');

    Route::prefix('sync')->name('sync.')->group(function (): void {
        Route::get('/bootstrap', [SyncController::class, 'bootstrap'])->name('bootstrap');
        Route::get('/pull', [SyncController::class, 'pull'])->name('pull');
        Route::post('/push', [SyncController::class, 'push'])->name('push');
    });

    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('can:manage-admin');
        Route::resource('statuses', TaskStatusController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('can:manage-admin');
        Route::resource('organizations', OrganizationController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('can:manage-tasks');
    });
});
