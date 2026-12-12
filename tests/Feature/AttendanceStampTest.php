<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceStampTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * ID 6: 出勤ボタンが正しく機能する & 出勤時刻が勤怠一覧画面で確認できる
     */
    public function test_user_can_clock_in_and_see_it_in_list()
    {
        $now = Carbon::create(2026, 12, 12, 9, 0, 0);
        Carbon::setTestNow($now);

        $user = User::factory()->create([
            'admin_status' => false,
            'attendance_status' => '勤務外',
        ]);

        $this->actingAs($user)->get('/attendance')->assertSee('出勤');

        $this->actingAs($user)->post('/attendance', ['action' => 'clock_in'])
            ->assertRedirect('/attendance');

        $this->actingAs($user)->get('/attendance')->assertSee('出勤中');

        $this->actingAs($user)->get('/attendance/list')
            ->assertSee('12/12')
            ->assertSee('09:00');
    }

    /**
     * ID 6: 出勤は一日一回のみできる（退勤済ユーザーには出勤ボタンが表示されない）
     */
    public function test_user_cannot_clock_in_twice_in_a_day()
    {
        $now = Carbon::create(2026, 12, 12, 18, 0, 0);
        Carbon::setTestNow($now);

        $user = User::factory()->create([
            'admin_status' => false,
            'attendance_status' => '退勤済',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-12',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance');
        $response->assertDontSee('value="clock_in"', false);
    }

    /**
     * ID 7: 休憩機能（休憩入・休憩戻が何回でもでき、一覧で休憩合計が確認できる）
     */
    public function test_user_can_take_multiple_breaks_and_see_total_in_list()
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 9, 0, 0));

        $user = User::factory()->create([
            'admin_status' => false,
            'attendance_status' => '出勤中',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-12',
            'clock_in' => '09:00:00',
        ]);

        // 1回目休憩入 (12:00)
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 12, 0, 0));
        $this->actingAs($user)->get('/attendance')->assertSee('休憩入');
        $this->actingAs($user)->post('/attendance', ['action' => 'break_in']);
        $this->actingAs($user)->get('/attendance')->assertSee('休憩中');

        // 1回目休憩戻 (12:30)
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 12, 30, 0));
        $this->actingAs($user)->get('/attendance')->assertSee('休憩戻');
        $this->actingAs($user)->post('/attendance', ['action' => 'break_out']);
        $this->actingAs($user)->get('/attendance')->assertSee('出勤中');

        // 2回目休憩入 (15:00) -> 休憩戻 (15:15)
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 15, 0, 0));
        $this->actingAs($user)->post('/attendance', ['action' => 'break_in']);
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 15, 15, 0));
        $this->actingAs($user)->post('/attendance', ['action' => 'break_out']);

        // 退勤して合計休憩時間(00:45)を確定
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 18, 0, 0));
        $this->actingAs($user)->post('/attendance', ['action' => 'clock_out']);

        $this->actingAs($user)->get('/attendance/list')
            ->assertSee('0:45');
    }

    /**
     * ID 8: 退勤ボタンが正しく機能し、退勤時刻が勤怠一覧画面で確認できる
     */
    public function test_user_can_clock_out_and_see_it_in_list()
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 9, 0, 0));

        $user = User::factory()->create([
            'admin_status' => false,
            'attendance_status' => '出勤中',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-12',
            'clock_in' => '09:00:00',
        ]);

        $this->actingAs($user)->get('/attendance')->assertSee('退勤');

        Carbon::setTestNow(Carbon::create(2026, 12, 12, 18, 0, 0));
        $this->actingAs($user)->post('/attendance', ['action' => 'clock_out'])
            ->assertRedirect('/attendance');

        $this->actingAs($user)->get('/attendance')->assertSee('退勤済');

        $this->actingAs($user)->get('/attendance/list')
            ->assertSee('18:00');
    }
}
