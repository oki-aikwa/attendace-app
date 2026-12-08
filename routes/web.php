<?php

use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\CorrectionRequestController;
use Illuminate\Support\Facades\Route;

// 管理者認証ルート
Route::get('/admin/login', [AdminAuthController::class, 'showLoginForm'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'login']);
Route::post('/admin/logout', [AdminAuthController::class, 'logout'])->middleware('auth')->name('admin.logout');

// 一般ユーザー・共通保護ルート
Route::middleware(['auth'])->group(function () {
    // 勤怠打刻画面・打刻処理
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');

    // 月次勤怠一覧（必ず /attendance/{id} より上に定義）
    Route::get('/attendance/list', [AttendanceController::class, 'list'])->name('attendance.list');

    // 勤怠詳細画面
    Route::get('/attendance/{id}', [AttendanceController::class, 'detail'])->name('attendance.detail');

    // 修正申請処理（CorrectionRequestController を呼ぶ）
    Route::post('/attendance/{id}', [CorrectionRequestController::class, 'store'])->name('attendance.update');

    // 申請一覧画面（CorrectionRequestController を呼ぶ）
    Route::get('/stamp_correction_request/list', [CorrectionRequestController::class, 'list'])->name('application.list');
});

// 管理者保護ルート（マイルストーン7で本格実装）
Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/admin/attendance/list', function () {
        return '管理者ログイン成功（次回勤怠一覧画面）';
    })->name('admin.attendance.list');
});
