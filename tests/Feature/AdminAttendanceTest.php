<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * ID 12: その日になされた全ユーザーの勤怠情報が正確に確認できる & 現在の日付・前日・翌日遷移
     */
    public function test_admin_can_view_daily_attendance_list_and_navigate_days()
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12));

        $admin = User::factory()->create(['admin_status' => true]);
        $user1 = User::factory()->create(['name' => 'スタッフA', 'admin_status' => false]);
        $user2 = User::factory()->create(['name' => 'スタッフB', 'admin_status' => false]);

        AttendanceRecord::create([
            'user_id' => $user1->id,
            'date' => '2026-12-12',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'total_break_time' => '01:00:00',
            'total_time' => '08:00:00',
        ]);
        AttendanceRecord::create([
            'user_id' => $user2->id,
            'date' => '2026-12-12',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
            'total_break_time' => '01:00:00',
            'total_time' => '08:00:00',
        ]);

        AttendanceRecord::create([
            'user_id' => $user1->id,
            'date' => '2026-12-11',
            'clock_in' => '08:30:00',
            'clock_out' => '17:30:00',
        ]);

        AttendanceRecord::create([
            'user_id' => $user2->id,
            'date' => '2026-12-13',
            'clock_in' => '11:00:00',
            'clock_out' => '20:00:00',
        ]);

        $this->actingAs($admin)->get('/admin/attendance/list')
            ->assertStatus(200)
            ->assertSee('2026/12/12')
            ->assertSee('スタッフA')
            ->assertSee('09:00')
            ->assertSee('18:00')
            ->assertSee('スタッフB')
            ->assertSee('10:00')
            ->assertSee('19:00');

        $this->actingAs($admin)->get('/admin/attendance/list?date=2026-12-11')
            ->assertStatus(200)
            ->assertSee('2026/12/11')
            ->assertSee('08:30')
            ->assertSee('17:30');

        $this->actingAs($admin)->get('/admin/attendance/list?date=2026-12-13')
            ->assertStatus(200)
            ->assertSee('2026/12/13')
            ->assertSee('11:00')
            ->assertSee('20:00');
    }

    /**
     * ID 13: 勤怠詳細画面に表示されるデータが選択したものになっている
     */
    public function test_admin_can_view_selected_attendance_detail()
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['name' => '佐藤花子', 'admin_status' => false]);

        $record = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-12',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => '通常勤務',
        ]);

        BreakTime::create([
            'attendance_record_id' => $record->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $this->actingAs($admin)->get('/attendance/' . $record->id)
            ->assertStatus(200)
            ->assertSee('佐藤花子')
            ->assertSee('2026年')
            ->assertSee('12月12日')
            ->assertSee('09:15')
            ->assertSee('18:15')
            ->assertSee('12:00')
            ->assertSee('13:00')
            ->assertSee('通常勤務');
    }

    /**
     * ID 13: 管理者による勤怠詳細修正のバリデーションエラー（4パターン）
     */
    public function test_admin_attendance_update_validation_errors()
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['admin_status' => false]);

        $record = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-12',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $this->actingAs($admin)->post('/attendance/' . $record->id, [
            'new_clock_in' => '19:00',
            'new_clock_out' => '18:00',
            'comment' => '管理者修正',
        ])->assertSessionHasErrors([
                    'new_clock_in' => '出勤時間もしくは退勤時間が不適切な値です',
                ]);

        $this->actingAs($admin)->post('/attendance/' . $record->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in0' => '19:00',
            'new_break_out0' => '19:30',
            'comment' => '管理者修正',
        ])->assertSessionHasErrors([
                    'new_break_in.0' => '休憩時間が不適切な値です',
                ]);

        $this->actingAs($admin)->post('/attendance/' . $record->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in0' => '12:00',
            'new_break_out0' => '19:00',
            'comment' => '管理者修正',
        ])->assertSessionHasErrors([
                    'new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です',
                ]);

        $this->actingAs($admin)->post('/attendance/' . $record->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'comment' => '',
        ])->assertSessionHasErrors([
                    'comment' => '備考を記入してください',
                ]);
    }
}
