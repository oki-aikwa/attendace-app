<?php

use App\Http\Controllers\AdminAttendanceController;
use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\CorrectionRequestController;
use Illuminate\Support\Facades\Route;

// 管理者認証ルート
Route::get('/admin/login', [AdminAuthController::class, 'showLoginForm'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'login']);
Route::post('/admin/logout', [AdminAuthController::class, 'logout'])->middleware('auth')->name('admin.logout');

// 一般ユーザー専用ルート（メール認証必須）
Route::middleware(['auth', 'verified'])->group(function () {
    // 勤怠打刻画面・打刻処理
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');

    // 月次勤怠一覧（一般ユーザー）
    Route::get('/attendance/list', [AttendanceController::class, 'list'])->name('attendance.list');
});

// 一般ユーザー・管理者共通保護ルート
Route::middleware(['auth'])->group(function () {
    // 勤怠詳細画面（一般ユーザー・管理者共通URL）
    Route::get('/attendance/{id}', [AttendanceController::class, 'detail'])->name('attendance.detail');

    // 修正申請・直接更新処理（一般ユーザー・管理者共通URL）
    Route::post('/attendance/{id}', [CorrectionRequestController::class, 'store'])->name('attendance.update');

    // 申請一覧画面（一般ユーザー・管理者共通URL）
    Route::get('/stamp_correction_request/list', [CorrectionRequestController::class, 'list'])->name('application.list');
});

// 管理者保護ルート
Route::middleware(['auth', 'admin'])->group(function () {
    // 管理者日次勤怠一覧
    Route::get('/admin/attendance/list', [AdminAttendanceController::class, 'list'])->name('admin.attendance.list');

    // スタッフ一覧
    Route::get('/admin/staff/list', [AdminAttendanceController::class, 'staffList'])->name('admin.staff.list');

    // スタッフ別月次勤怠一覧
    Route::get('/admin/attendance/staff/{id}', [AdminAttendanceController::class, 'staffAttendanceList'])->name('admin.staff.attendance');

    // スタッフ別月次勤怠CSV出力
    Route::post('/export', [AdminAttendanceController::class, 'exportCsv'])->name('admin.staff.attendance.export');

    // 修正申請承認画面・承認処理
    Route::get('/stamp_correction_request/approve/{id}', [CorrectionRequestController::class, 'approveForm'])->name('admin.approve.form');
    Route::post('/stamp_correction_request/approve/{id}', [CorrectionRequestController::class, 'approve'])->name('admin.approve');
});

// 一般ユーザー専用ルート（メール認証必須）
Route::middleware(['auth', 'verified'])->group(function () {
    // 勤怠打刻画面・打刻処理
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');

    // 月次勤怠一覧（一般ユーザー）
    Route::get('/attendance/list', [AttendanceController::class, 'list'])->name('attendance.list');
});

// 一般ユーザー・管理者共通保護ルート
Route::middleware(['auth'])->group(function () {
    // 勤怠詳細画面（一般ユーザー・管理者共通URL）
    Route::get('/attendance/{id}', [AttendanceController::class, 'detail'])->name('attendance.detail');

    // 修正申請・直接更新処理（一般ユーザー・管理者共通URL）
    Route::post('/attendance/{id}', [CorrectionRequestController::class, 'store'])->name('attendance.update');

    // 申請一覧画面（一般ユーザー・管理者共通URL）
    Route::get('/stamp_correction_request/list', [CorrectionRequestController::class, 'list'])->name('application.list');
});
