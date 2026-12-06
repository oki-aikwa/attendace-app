<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AttendanceController extends Controller
{
    public function index()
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

    public function store(Request $request)
    {
        $user = Auth::user();
        $action = $request->input('action');
        $today = Carbon::today();
        $nowTime = Carbon::now()->format('H:i:s');

        DB::transaction(function () use ($user, $action, $today, $nowTime) {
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

                $totalBreakSeconds = 0;
                foreach ($breaks as $break) {
                    $in = Carbon::parse($break->break_in);
                    $out = Carbon::parse($break->break_out);
                    $totalBreakSeconds += $in->diffInSeconds($out);
                }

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
}
