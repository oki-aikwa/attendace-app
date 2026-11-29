<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\AttendanceCorrectRequest;
use App\Models\ProposalBreak;
use Carbon\Carbon;

class AttendanceRecordsTableSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();

        foreach ($users as $user) {
            // 過去5ヶ月分の平日15日ずつ（計75日分）の通常勤務データを作成
            for ($m = 5; $m >= 1; $m--) {
                $startOfMonth = Carbon::today()->subMonths($m)->startOfMonth();
                $createdDays = 0;
                $dayOffset = 0;

                while ($createdDays < 15) {
                    $targetDate = $startOfMonth->copy()->addDays($dayOffset);
                    $dayOffset++;

                    if ($targetDate->isWeekend()) {
                        continue;
                    }

                    $record = AttendanceRecord::create([
                        'user_id' => $user->id,
                        'date' => $targetDate->format('Y-m-d'),
                        'clock_in' => '09:00:00',
                        'clock_out' => '18:00:00',
                        'total_break_time' => '01:00:00',
                        'total_time' => '08:00:00',
                        'comment' => null,
                    ]);

                    BreakTime::create([
                        'attendance_record_id' => $record->id,
                        'break_in' => '12:00:00',
                        'break_out' => '13:00:00',
                    ]);

                    $createdDays++;
                }
            }

            // 当月の直近の勤怠データ（17日分・当日は打刻テストのため昨日まで遡って作成）
            $patterns = array_merge(
                array_fill(0, 10, ['in' => '09:00:00', 'out' => '18:00:00', 'total' => '08:00:00']), // 通常10日
                array_fill(0, 3, ['in' => '09:30:00', 'out' => '18:00:00', 'total' => '07:30:00']), // 遅刻3日
                array_fill(0, 2, ['in' => '09:00:00', 'out' => '17:00:00', 'total' => '07:00:00']), // 早退2日
                array_fill(0, 1, ['in' => '09:00:00', 'out' => '20:00:00', 'total' => '10:00:00']), // 残業1日
                array_fill(0, 1, ['in' => '08:00:00', 'out' => '21:00:00', 'total' => '12:00:00'])  // 長時間労働1日
            );

            foreach ($patterns as $index => $pattern) {
                $targetDate = Carbon::yesterday()->subDays($index);

                $record = AttendanceRecord::create([
                    'user_id' => $user->id,
                    'date' => $targetDate->format('Y-m-d'),
                    'clock_in' => $pattern['in'],
                    'clock_out' => $pattern['out'],
                    'total_break_time' => '01:00:00',
                    'total_time' => $pattern['total'],
                    'comment' => null,
                ]);

                BreakTime::create([
                    'attendance_record_id' => $record->id,
                    'break_in' => '12:00:00',
                    'break_out' => '13:00:00',
                ]);

                // ユーザー1の直近データに修正申請のテストデータを1件作成
                if ($user->email === 'user1@example.com' && $index === 0) {
                    $request = AttendanceCorrectRequest::create([
                        'attendance_record_id' => $record->id,
                        'user_id' => $user->id,
                        'approval_status' => '承認待ち',
                        'application_date' => Carbon::today()->format('Y-m-d'),
                        'new_date' => $targetDate->format('Y-m-d'),
                        'new_clock_in' => '09:15:00',
                        'new_clock_out' => '18:15:00',
                        'comment' => '打刻時刻の修正を申請します。',
                    ]);

                    ProposalBreak::create([
                        'attendance_correct_request_id' => $request->id,
                        'break_in' => '12:00:00',
                        'break_out' => '13:00:00',
                    ]);
                }
            }
        }
    }
}