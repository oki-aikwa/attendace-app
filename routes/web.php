<?php

use App\Http\Controllers\AdminAuthController;
use Illuminate\Support\Facades\Route;

// 管理者認証ルート
Route::get('/admin/login', [AdminAuthController::class, 'showLoginForm'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'login']);
Route::post('/admin/logout', [AdminAuthController::class, 'logout'])->middleware('auth')->name('admin.logout');

// 一般ユーザー保護ルート（次のマイルストーン5で実装）
Route::middleware(['auth'])->group(function () {
    Route::get('/attendance', function () {
        return view('user.attendance-register', [
            'user' => auth()->user(),
            'formattedDate' => now()->isoFormat('YYYY年M月D日(ddd)'),
            'formattedTime' => now()->format('H:i'),
        ]);
    })->name('attendance.index');
});

// 管理者保護ルート（次のマイルストーン7で実装）
Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/admin/attendance/list', function () {
        return '管理者ログイン成功（日次勤怠一覧画面）';
    })->name('admin.attendance.list');
});