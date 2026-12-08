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

        // 一般ユーザー一覧（admin_status = 0）
        $users = User::where('admin_status', 0)->get();

        // 対象日の全ユーザーの勤怠データを取得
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
    // 管理者勤怠詳細画面（AttendanceController@detail から権限分岐で呼び出し）
    public function detail(int $id): View
    {
        $record = AttendanceRecord::with('user')->findOrFail($id);
        $user = $record->user;
        $targetDate = Carbon::parse($record->date);

        // リレーション名に依存せず BreakTime モデルから直接取得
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


    // 管理者による勤怠・休憩の直接更新処理（CorrectionRequestController@store から権限分岐で呼び出し）
    public function update(AttendanceCorrectionRequest $request, int $id): RedirectResponse
    {
        $record = AttendanceRecord::findOrFail($id);

        DB::transaction(function () use ($request, $record): void {
            // 1. 既存の休憩レコードを一度削除し、入力された休憩データで再登録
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

            // 2. 出退勤時間から合計休憩時間・合計勤務時間を再計算
            $clockIn = Carbon::createFromFormat('H:i', $request->new_clock_in);
            $clockOut = Carbon::createFromFormat('H:i', $request->new_clock_out);
            $grossSeconds = $clockIn->diffInSeconds($clockOut);
            $workSeconds = max(0, $grossSeconds - $totalBreakSeconds);

            // 3. 勤怠レコードを直接更新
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
}
