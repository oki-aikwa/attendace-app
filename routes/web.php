<?php

use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AttendanceController;
use Illuminate\Support\Facades\Route;

// 管理者認証ルート
Route::get('/admin/login', [AdminAuthController::class, 'showLoginForm'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'login']);
Route::post('/admin/logout', [AdminAuthController::class, 'logout'])->middleware('auth')->name('admin.logout');

// 一般ユーザー保護ルート
Route::middleware(['auth'])->group(function () {
    // 勤怠打刻画面・打刻処理
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');
});

// 管理者保護ルート（マイルストーン7で本格実装）
Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/admin/attendance/list', function () {
        return '管理者ログイン成功（日次勤怠一覧画面）';
    })->name('admin.attendance.list');
});
