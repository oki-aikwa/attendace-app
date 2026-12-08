<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceCorrectionRequest;
use App\Models\AttendanceCorrectRequest;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CorrectionRequestController extends Controller
{
    // 修正申請処理（共通URL POST /attendance/{id} での管理者・一般ユーザー分岐）
    public function store(AttendanceCorrectionRequest $request, int $id): RedirectResponse
    {
        // 管理者の場合は直接更新処理へ分岐
        if ((int) Auth::user()->admin_status === 1) {
            return app(AdminAttendanceController::class)->update($request, $id);
        }

        // 一般ユーザーの場合は修正申請を登録
        $attendance = AttendanceRecord::where('user_id', Auth::id())->findOrFail($id);

        DB::transaction(function () use ($request, $attendance): void {
            $correction = AttendanceCorrectRequest::create([
                'attendance_record_id' => $attendance->id,
                'user_id' => Auth::id(),
                'approval_status' => '承認待ち',
                'application_date' => Carbon::today()->toDateString(),
                'new_date' => $attendance->date,
                'new_clock_in' => $request->new_clock_in,
                'new_clock_out' => $request->new_clock_out,
                'comment' => $request->comment,
            ]);

            $breakIns = $request->input('new_break_in', []);
            $breakOuts = $request->input('new_break_out', []);

            foreach ($breakIns as $index => $breakIn) {
                $breakOut = $breakOuts[$index] ?? null;
                if (!empty($breakIn) && !empty($breakOut)) {
                    $correction->proposalBreaks()->create([
                        'break_start' => $breakIn,
                        'break_end' => $breakOut,
                    ]);
                }
            }
        });

        return redirect('/attendance/' . $attendance->id);
    }

    // 申請一覧画面
    public function list(): View
    {
        $user = Auth::user();

        if ((int) $user->admin_status === 1) {
            $applications = AttendanceCorrectRequest::with('user')
                ->orderBy('created_at', 'desc')
                ->get();

            return view('admin.admin-application-list', compact('applications'));
        }

        $applications = AttendanceCorrectRequest::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get();

        $formattedApplications = $applications->map(function (AttendanceCorrectRequest $app): array {
            return [
                'id' => $app->attendance_record_id,
                'approval_status' => $app->approval_status,
                'date' => Carbon::parse($app->new_date)->format('Y/m/d'),
                'comment' => $app->comment,
                'application_date' => Carbon::parse($app->application_date)->format('Y/m/d'),
            ];
        })->all();

        return view('user.user-application-list', compact('formattedApplications', 'user'));
    }
}
