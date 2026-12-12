<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * ID 4: 現在の日時情報がUIと同じ形式で出力されている
     */
    public function test_current_datetime_is_displayed_in_correct_format()
    {
        $now = Carbon::create(2026, 12, 12, 9, 30, 0);
        Carbon::setTestNow($now);

        $user = User::factory()->create([
            'admin_status' => false,
            'attendance_status' => '勤務外',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('2026年12月12日(土)');
        $response->assertSee('09:30');
    }

    /**
     * ID 5: 勤務外の場合、勤怠ステータスが正しく表示される
     */
    public function test_status_off_duty_is_displayed()
    {
        $user = User::factory()->create([
            'admin_status' => false,
            'attendance_status' => '勤務外',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('勤務外');
    }

    /**
     * ID 5: 出勤中の場合、勤怠ステータスが正しく表示される
     */
    public function test_status_working_is_displayed()
    {
        $user = User::factory()->create([
            'admin_status' => false,
            'attendance_status' => '出勤中',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => Carbon::today()->format('Y-m-d'),
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('出勤中');
    }

    /**
     * ID 5: 休憩中の場合、勤怠ステータスが正しく表示される
     */
    public function test_status_on_break_is_displayed()
    {
        $user = User::factory()->create([
            'admin_status' => false,
            'attendance_status' => '休憩中',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => Carbon::today()->format('Y-m-d'),
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('休憩中');
    }

    /**
     * ID 5: 退勤済の場合、勤怠ステータスが正しく表示される
     */
    public function test_status_clocked_out_is_displayed()
    {
        $user = User::factory()->create([
            'admin_status' => false,
            'attendance_status' => '退勤済',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => Carbon::today()->format('Y-m-d'),
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('退勤済');
    }
}
