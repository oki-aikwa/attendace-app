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


        Carbon::setTestNow(Carbon::create(2026, 12, 12, 12, 0, 0));
        $this->actingAs($user)->get('/attendance')->assertSee('休憩入');
        $this->actingAs($user)->post('/attendance', ['action' => 'break_in']);
        $this->actingAs($user)->get('/attendance')->assertSee('休憩中');


        Carbon::setTestNow(Carbon::create(2026, 12, 12, 12, 30, 0));
        $this->actingAs($user)->get('/attendance')->assertSee('休憩戻');
        $this->actingAs($user)->post('/attendance', ['action' => 'break_out']);
        $this->actingAs($user)->get('/attendance')->assertSee('出勤中');

        Carbon::setTestNow(Carbon::create(2026, 12, 12, 15, 0, 0));
        $this->actingAs($user)->post('/attendance', ['action' => 'break_in']);
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 15, 15, 0));
        $this->actingAs($user)->post('/attendance', ['action' => 'break_out']);


        Carbon::setTestNow(Carbon::create(2026, 12, 12, 18, 0, 0));
        $this->actingAs($user)->post('/attendance', ['action' => 'clock_out']);

        $this->actingAs($user)->get('/attendance/list')
            ->assertSee('0:45');
    }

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
