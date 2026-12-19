<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrectRequest;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\ProposalBreak;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    /**
     * 一般ユーザーの打刻画面を表示する
     *
     * @return View
     */
    public function index(): View
    {
        $user = Auth::user();
        $today = Carbon::today();

        $todayRecord = AttendanceRecord::where('user_id', $user->id)
            ->whereDate('date', $today)
            ->first();

        if (!$todayRecord && $user->attendance_status !== '勤務外') {
            $user->attendance_status = '勤務外';
            $user->save();
        }

        $weekDays = ['日', '月', '火', '水', '木', '金', '土'];
        $now = Carbon::now();
        $formattedDate = $now->format('Y年n月j日') . '(' . $weekDays[$now->dayOfWeek] . ')';
        $formattedTime = $now->format('H:i');

        return view('user.attendance-register', compact('user', 'formattedDate', 'formattedTime'));
    }

    /**
     * 出勤・休憩・退勤の打刻処理を実行する
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $action = $request->input('action');
        $today = Carbon::today();
        $nowTime = Carbon::now()->format('H:i:s');

        DB::transaction(function () use ($user, $action, $today, $nowTime): void {
            if ($action === 'clock_in' && $user->attendance_status === '勤務外') {
                $exists = AttendanceRecord::where('user_id', $user->id)
                    ->whereDate('date', $today)
                    ->exists();

                if (!$exists) {
                    AttendanceRecord::create([
                        'user_id' => $user->id,
                        'date' => $today->format('Y-m-d'),
                        'clock_in' => $nowTime,
                    ]);

                    $user->attendance_status = '出勤中';
                    $user->save();
                }
            }

            $record = AttendanceRecord::where('user_id', $user->id)
                ->whereDate('date', $today)
                ->first();

            if (!$record) {
                return;
            }

            if ($action === 'break_in' && $user->attendance_status === '出勤中') {
                BreakTime::create([
                    'attendance_record_id' => $record->id,
                    'break_in' => $nowTime,
                ]);

                $user->attendance_status = '休憩中';
                $user->save();
            }

            if ($action === 'break_out' && $user->attendance_status === '休憩中') {
                $latestBreak = BreakTime::where('attendance_record_id', $record->id)
                    ->whereNull('break_out')
                    ->latest('id')
                    ->first();

                if ($latestBreak) {
                    $latestBreak->break_out = $nowTime;
                    $latestBreak->save();
                }

                $user->attendance_status = '出勤中';
                $user->save();
            }

            if ($action === 'clock_out' && $user->attendance_status === '出勤中') {
                $breaks = BreakTime::where('attendance_record_id', $record->id)
                    ->whereNotNull('break_out')
                    ->get();

                $totalBreakSeconds = $breaks->sum(function (BreakTime $break): int {
                    $in = Carbon::parse($break->break_in);
                    $out = Carbon::parse($break->break_out);

                    return $in->diffInSeconds($out);
                });

                $clockIn = Carbon::parse($record->clock_in);
                $clockOut = Carbon::parse($nowTime);
                $grossSeconds = $clockIn->diffInSeconds($clockOut);
                $workSeconds = max(0, $grossSeconds - $totalBreakSeconds);

                $record->clock_out = $nowTime;
                $record->total_break_time = gmdate('H:i:s', $totalBreakSeconds);
                $record->total_time = gmdate('H:i:s', $workSeconds);
                $record->save();

                $user->attendance_status = '退勤済';
                $user->save();
            }
        });

        return redirect('/attendance');
    }

    /**
     * 一般ユーザーの月次勤怠一覧画面を表示する
     *
     * @param Request $request
     * @return View
     */
    public function list(Request $request): View
    {
        $dateParam = $request->query('date', Carbon::now()->format('Y-m'));
        $date = Carbon::parse($dateParam . '-01');

        $previousMonth = $date->copy()->subMonth()->format('Y-m');
        $nextMonth = $date->copy()->addMonth()->format('Y-m');

        $records = AttendanceRecord::where('user_id', Auth::id())
            ->whereYear('date', $date->year)
            ->whereMonth('date', $date->month)
            ->orderBy('date', 'asc')
            ->get();

        $formattedAttendanceRecords = $records->map(function (AttendanceRecord $record): array {
            return [
                'id' => $record->id,
                'date' => Carbon::parse($record->date)->isoFormat('MM/DD(ddd)'),
                'clock_in' => $record->clock_in ? Carbon::parse($record->clock_in)->format('H:i') : '',
                'clock_out' => $record->clock_out ? Carbon::parse($record->clock_out)->format('H:i') : '',
                'total_break_time' => $record->total_break_time ? Carbon::parse($record->total_break_time)->format('H:i') : '',
                'total_time' => $record->total_time ? Carbon::parse($record->total_time)->format('H:i') : '',
            ];
        })->all();

        return view('user.user-attendance-list', compact(
            'date',
            'previousMonth',
            'nextMonth',
            'formattedAttendanceRecords'
        ));
    }

    /**
     * 勤怠詳細画面を表示する（管理者・一般ユーザーを権限で分岐）
     *
     * @param int $id
     * @return View
     */
    public function detail(int $id): View
    {
        $user = Auth::user();

        if ((int) $user->admin_status === 1) {
            return app(AdminAttendanceController::class)->detail($id);
        }

        $attendance = AttendanceRecord::with('breaks')
            ->where('user_id', $user->id)
            ->findOrFail($id);

        $application = AttendanceCorrectRequest::with('proposalBreaks')
            ->where('attendance_record_id', $attendance->id)
            ->where('approval_status', '承認待ち')
            ->first();

        if ($application) {
            $targetDate = Carbon::parse($application->new_date);
            $breaks = $application->proposalBreaks->map(function (ProposalBreak $break): array {
                return [
                    'break_in' => Carbon::parse($break->break_start)->format('H:i'),
                    'break_out' => Carbon::parse($break->break_end)->format('H:i'),
                ];
            })->all();

            $data = [
                'id' => $attendance->id,
                'application' => $application,
                'year' => $targetDate->format('Y年'),
                'date' => $targetDate->format('n月j日'),
                'clock_in' => Carbon::parse($application->new_clock_in)->format('H:i'),
                'clock_out' => Carbon::parse($application->new_clock_out)->format('H:i'),
                'breaks' => $breaks,
                'comment' => $application->comment,
            ];
        } else {
            $targetDate = Carbon::parse($attendance->date);
            $breaks = $attendance->breaks->map(function (BreakTime $break): array {
                return [
                    'break_in' => $break->break_in ? Carbon::parse($break->break_in)->format('H:i') : '',
                    'break_out' => $break->break_out ? Carbon::parse($break->break_out)->format('H:i') : '',
                ];
            })->all();

            $data = [
                'id' => $attendance->id,
                'application' => null,
                'year' => $targetDate->format('Y年'),
                'date' => $targetDate->format('n月j日'),
                'clock_in' => $attendance->clock_in ? Carbon::parse($attendance->clock_in)->format('H:i') : '',
                'clock_out' => $attendance->clock_out ? Carbon::parse($attendance->clock_out)->format('H:i') : '',
                'breaks' => $breaks,
                'comment' => $attendance->content ?? '',
            ];
        }

        return view('user.user-detail', compact('user', 'data'));
    }
}
