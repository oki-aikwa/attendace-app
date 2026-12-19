<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceCorrectionRequest;
use App\Models\AttendanceCorrectRequest;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\ProposalBreak;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CorrectionRequestController extends Controller
{
    /**
     * 修正申請処理を実行する（管理者の場合は直接更新へ分岐）
     *
     * @param AttendanceCorrectionRequest $request
     * @param int $id
     * @return RedirectResponse
     */
    public function store(AttendanceCorrectionRequest $request, int $id): RedirectResponse
    {
        if ((int) Auth::user()->admin_status === 1) {
            return app(AdminAttendanceController::class)->update($request, $id);
        }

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

            collect($breakIns)->each(function (?string $breakIn, int|string $index) use ($breakOuts, $correction): void {
                $breakOut = $breakOuts[$index] ?? null;
                if (!empty($breakIn) && !empty($breakOut)) {
                    $correction->proposalBreaks()->create([
                        'break_in' => $breakIn,
                        'break_out' => $breakOut,
                    ]);
                }
            });
        });

        return redirect('/attendance/' . $attendance->id);
    }

    /**
     * 修正申請一覧画面を表示する（管理者・一般ユーザーを権限で分岐）
     *
     * @return View
     */
    public function list(): View
    {
        $user = Auth::user();

        if ((int) $user->admin_status === 1) {
            $applications = AttendanceCorrectRequest::with(['user', 'attendanceRecord'])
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

    /**
     * 修正申請承認画面を表示する
     *
     * @param int $id
     * @return View
     */
    public function approveForm(int $id): View
    {
        $application = AttendanceCorrectRequest::with(['user', 'proposalBreaks'])->findOrFail($id);
        $user = $application->user;

        return view('admin.admin-application-detail', compact('application', 'user'));
    }

    /**
     * 修正申請の承認処理を実行する
     *
     * @param int $id
     * @return RedirectResponse
     */
    public function approve(int $id): RedirectResponse
    {
        $application = AttendanceCorrectRequest::with('proposalBreaks')->findOrFail($id);

        if ($application->approval_status === '承認済み') {
            return redirect('/stamp_correction_request/approve/' . $application->id);
        }

        DB::transaction(function () use ($application): void {
            $record = AttendanceRecord::findOrFail($application->attendance_record_id);

            BreakTime::where('attendance_record_id', $record->id)->delete();

            $totalBreakSeconds = $application->proposalBreaks->sum(function (ProposalBreak $proposalBreak) use ($record): int {
                $inStr = Carbon::parse($proposalBreak->break_in)->format('H:i:s');
                $outStr = Carbon::parse($proposalBreak->break_out)->format('H:i:s');

                BreakTime::create([
                    'attendance_record_id' => $record->id,
                    'break_in' => $inStr,
                    'break_out' => $outStr,
                ]);

                $in = Carbon::parse($inStr);
                $out = Carbon::parse($outStr);

                return $in->diffInSeconds($out);
            });

            $clockIn = Carbon::parse($application->new_clock_in);
            $clockOut = Carbon::parse($application->new_clock_out);
            $grossSeconds = $clockIn->diffInSeconds($clockOut);
            $workSeconds = max(0, $grossSeconds - $totalBreakSeconds);

            $record->update([
                'date' => $application->new_date->format('Y-m-d'),
                'clock_in' => $clockIn->format('H:i:s'),
                'clock_out' => $clockOut->format('H:i:s'),
                'total_break_time' => gmdate('H:i:s', $totalBreakSeconds),
                'total_time' => gmdate('H:i:s', $workSeconds),
                'comment' => $application->comment,
            ]);

            $application->update([
                'approval_status' => '承認済み',
            ]);
        });

        return redirect('/stamp_correction_request/approve/' . $application->id);
    }
}
