<?php

namespace Tests\Feature;

use App\Models\AttendanceCorrectRequest;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserAttendanceDetailAndCorrectionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * ID 9: 勤怠一覧画面の当月・前月・翌月表示と詳細遷移
     */
    public function test_user_can_view_attendance_list_and_navigate_months()
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12));

        $user = User::factory()->create(['admin_status' => false]);

        $decRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-10',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-11-15',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2027-01-20',
            'clock_in' => '08:30:00',
            'clock_out' => '17:30:00',
        ]);

        $this->actingAs($user)->get('/attendance/list')
            ->assertStatus(200)
            ->assertSee('2026/12')
            ->assertSee('12/10')
            ->assertSee('/attendance/' . $decRecord->id);

        $this->actingAs($user)->get('/attendance/list?date=2026-11')
            ->assertStatus(200)
            ->assertSee('2026/11')
            ->assertSee('11/15');

        $this->actingAs($user)->get('/attendance/list?date=2027-01')
            ->assertStatus(200)
            ->assertSee('2027/01')
            ->assertSee('01/20');
    }

    /**
     * ID 10: 勤怠詳細画面の表示内容がログインユーザーの打刻と一致している
     */
    public function test_user_attendance_detail_displays_correct_data()
    {
        $user = User::factory()->create([
            'name' => '山田太郎',
            'admin_status' => false,
        ]);

        $record = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-12',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        BreakTime::create([
            'attendance_record_id' => $record->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/' . $record->id);

        $response->assertStatus(200)
            ->assertSee('山田太郎')
            ->assertSee('2026年')
            ->assertSee('12月12日')
            ->assertSee('09:00')
            ->assertSee('18:00')
            ->assertSee('12:00')
            ->assertSee('13:00');
    }

    /**
     * ID 11: 勤怠修正のバリデーションエラー確認（4パターン）
     */
    public function test_attendance_correction_validation_errors()
    {
        $user = User::factory()->create(['admin_status' => false]);
        $record = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-12',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        // 1. 出勤時間 > 退勤時間
        $this->actingAs($user)->post('/attendance/' . $record->id, [
            'new_clock_in' => '19:00',
            'new_clock_out' => '18:00',
            'comment' => '修正テスト',
        ])->assertSessionHasErrors([
                    'new_clock_in' => '出勤時間もしくは退勤時間が不適切な値です',
                ]);

        // 2. 休憩開始時間 > 退勤時間
        $this->actingAs($user)->post('/attendance/' . $record->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in0' => '19:00',
            'new_break_out0' => '19:30',
            'comment' => '修正テスト',
        ])->assertSessionHasErrors([
                    'new_break_in.0' => '休憩時間が不適切な値です',
                ]);

        // 3. 休憩終了時間 > 退勤時間
        $this->actingAs($user)->post('/attendance/' . $record->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in0' => '12:00',
            'new_break_out0' => '19:00',
            'comment' => '修正テスト',
        ])->assertSessionHasErrors([
                    'new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です',
                ]);

        // 4. 備考欄未入力
        $this->actingAs($user)->post('/attendance/' . $record->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'comment' => '',
        ])->assertSessionHasErrors([
                    'comment' => '備考を記入してください',
                ]);
    }

    /**
     * ID 11: 修正申請処理の実行と「承認待ち」「承認済み」一覧への表示
     */
    public function test_user_can_submit_correction_request_and_view_in_application_list()
    {
        $user = User::factory()->create([
            'name' => '山田太郎',
            'admin_status' => false,
        ]);

        $record = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-12',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $this->actingAs($user)->post('/attendance/' . $record->id, [
            'new_clock_in' => '09:30',
            'new_clock_out' => '18:30',
            'new_break_in0' => '12:00',
            'new_break_out0' => '13:00',
            'comment' => '電車遅延のため修正',
        ])->assertRedirect('/attendance/' . $record->id);

        $this->assertDatabaseHas('attendance_correct_requests', [
            'attendance_record_id' => $record->id,
            'user_id' => $user->id,
            'approval_status' => '承認待ち',
            'comment' => '電車遅延のため修正',
        ]);

        $approvedRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-11',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        AttendanceCorrectRequest::create([
            'attendance_record_id' => $approvedRecord->id,
            'user_id' => $user->id,
            'approval_status' => '承認済み',
            'application_date' => '2026-12-11',
            'new_date' => '2026-12-11',
            'new_clock_in' => '09:00:00',
            'new_clock_out' => '18:00:00',
            'comment' => '承認済みコメント',
        ]);

        $this->actingAs($user)->get('/stamp_correction_request/list')
            ->assertStatus(200)
            ->assertSee('承認待ち')
            ->assertSee('電車遅延のため修正')
            ->assertSee('承認済み')
            ->assertSee('承認済みコメント')
            ->assertSee('/application/' . $record->id);
    }
}
