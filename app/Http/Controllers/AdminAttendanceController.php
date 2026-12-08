<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminAttendanceController extends Controller
{
    // 管理者日次勤怠一覧画面（GET /admin/attendance/list）
    public function list(Request $request): View
    {
        $dateParam = $request->query('date', Carbon::today()->format('Y-m-d'));
        $date = Carbon::parse($dateParam);

        $previousDay = $date->copy()->subDay()->format('Y-m-d');
        $nextDay = $date->copy()->addDay()->format('Y-m-d');

        $users = User::where('admin_status', 0)->get();
        $attendanceRecords = AttendanceRecord::whereDate('date', $date->format('Y-m-d'))->get();

        return view('admin.admin-attendance-list', compact(
            'date',
            'previousDay',
            'nextDay',
            'users',
            'attendanceRecords'
        ));
    }

    // 管理者勤怠詳細画面（AttendanceController@detail から権限分岐で呼び出し）
    public function detail(int $id): View
    {
        $record = AttendanceRecord::with('user')->findOrFail($id);
        $user = $record->user;
        $targetDate = Carbon::parse($record->date);

        $breakTimes = BreakTime::where('attendance_record_id', $record->id)->get();
        $breaks = $breakTimes->map(function (BreakTime $break): array {
            return [
                'break_in' => $break->break_in ? Carbon::parse($break->break_in)->format('H:i') : '',
                'break_out' => $break->break_out ? Carbon::parse($break->break_out)->format('H:i') : '',
            ];
        })->all();

        $attendanceRecord = [
            'id' => $record->id,
            'year' => $targetDate->format('Y年'),
            'date' => $targetDate->format('n月j日'),
            'clock_in' => $record->clock_in ? Carbon::parse($record->clock_in)->format('H:i') : '',
            'clock_out' => $record->clock_out ? Carbon::parse($record->clock_out)->format('H:i') : '',
            'breaks' => $breaks,
            'comment' => $record->comment ?? '',
        ];

        return view('admin.admin-detail', compact('user', 'attendanceRecord'));
    }

    // 管理者による勤怠・休憩の直接更新処理
    public function update(AttendanceCorrectionRequest $request, int $id): RedirectResponse
    {
        $record = AttendanceRecord::findOrFail($id);

        DB::transaction(function () use ($request, $record): void {
            BreakTime::where('attendance_record_id', $record->id)->delete();

            $breakIns = $request->input('new_break_in', []);
            $breakOuts = $request->input('new_break_out', []);
            $totalBreakSeconds = 0;

            foreach ($breakIns as $index => $breakIn) {
                $breakOut = $breakOuts[$index] ?? null;
                if (!empty($breakIn) && !empty($breakOut)) {
                    BreakTime::create([
                        'attendance_record_id' => $record->id,
                        'break_in' => $breakIn,
                        'break_out' => $breakOut,
                    ]);

                    $in = Carbon::createFromFormat('H:i', $breakIn);
                    $out = Carbon::createFromFormat('H:i', $breakOut);
                    $totalBreakSeconds += $in->diffInSeconds($out);
                }
            }

            $clockIn = Carbon::createFromFormat('H:i', $request->new_clock_in);
            $clockOut = Carbon::createFromFormat('H:i', $request->new_clock_out);
            $grossSeconds = $clockIn->diffInSeconds($clockOut);
            $workSeconds = max(0, $grossSeconds - $totalBreakSeconds);

            $record->update([
                'clock_in' => $request->new_clock_in,
                'clock_out' => $request->new_clock_out,
                'total_break_time' => gmdate('H:i:s', $totalBreakSeconds),
                'total_time' => gmdate('H:i:s', $workSeconds),
                'comment' => $request->comment,
            ]);
        });

        return redirect('/attendance/' . $record->id);
    }

    // ▼ ここからマイルストーン8追加分（スタッフ一覧・スタッフ別月次勤怠） ▼

    // スタッフ一覧画面（GET /admin/staff/list）
    public function staffList(): View
    {
        $users = User::where('admin_status', 0)->get();

        return view('admin.staff-list', compact('users'));
    }

    // スタッフ別月次勤怠一覧画面（GET /admin/attendance/staff/{id}）
    public function staffAttendanceList(Request $request, int $id): View
    {
        $user = User::where('admin_status', 0)->findOrFail($id);

        $dateParam = $request->query('date', Carbon::now()->format('Y-m'));
        $date = Carbon::parse($dateParam . '-01');

        $previousMonth = $date->copy()->subMonth()->format('Y-m');
        $nextMonth = $date->copy()->addMonth()->format('Y-m');

        $records = AttendanceRecord::where('user_id', $user->id)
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

        return view('admin.staff-attendance-list', compact(
            'user',
            'date',
            'previousMonth',
            'nextMonth',
            'formattedAttendanceRecords'
        ));
    }
}
