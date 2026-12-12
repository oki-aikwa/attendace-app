<?php

namespace Tests\Feature;

use App\Models\AttendanceCorrectRequest;
use App\Models\AttendanceRecord;
use App\Models\ProposalBreak;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminStaffAndApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * ID 14: 管理者ユーザーが全一般ユーザーの「氏名」「メールアドレス」を確認できる
     */
    public function test_admin_can_view_all_staff_names_and_emails()
    {
        $admin = User::factory()->create(['admin_status' => true]);
        User::factory()->create([
            'name' => '一般ユーザー1',
            'email' => 'staff1@example.com',
            'admin_status' => false,
        ]);
        User::factory()->create([
            'name' => '一般ユーザー2',
            'email' => 'staff2@example.com',
            'admin_status' => false,
        ]);

        $this->actingAs($admin)->get('/admin/staff/list')
            ->assertStatus(200)
            ->assertSee('一般ユーザー1')
            ->assertSee('staff1@example.com')
            ->assertSee('一般ユーザー2')
            ->assertSee('staff2@example.com');
    }

    /**
     * ID 14: ユーザーの勤怠情報が正しく表示され、前月・翌月・詳細画面へ遷移できる
     */
    public function test_admin_can_view_staff_monthly_attendance_and_navigate()
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12));

        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['name' => '田中一郎', 'admin_status' => false]);

        $decRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-10',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-11-05',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2027-01-15',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
        ]);

        $this->actingAs($admin)->get('/admin/attendance/staff/' . $user->id)
            ->assertStatus(200)
            ->assertSee('田中一郎')
            ->assertSee('2026/12')
            ->assertSee('12/10')
            ->assertSee('09:00')
            ->assertSee('/attendance/' . $decRecord->id);

        $this->actingAs($admin)->get('/admin/attendance/staff/' . $user->id . '?date=2026-11')
            ->assertStatus(200)
            ->assertSee('2026/11')
            ->assertSee('11/05');

        $this->actingAs($admin)->get('/admin/attendance/staff/' . $user->id . '?date=2027-01')
            ->assertStatus(200)
            ->assertSee('2027/01')
            ->assertSee('01/15');
    }

    /**
     * ID 15: 承認待ち・承認済みの修正申請一覧、詳細表示、承認処理の実行
     */
    public function test_admin_can_view_and_approve_correction_requests()
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $user = User::factory()->create(['name' => '鈴木次郎', 'admin_status' => false]);

        $record1 = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-10',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $pendingRequest = AttendanceCorrectRequest::create([
            'attendance_record_id' => $record1->id,
            'user_id' => $user->id,
            'approval_status' => '承認待ち',
            'application_date' => '2026-12-11',
            'new_date' => '2026-12-10',
            'new_clock_in' => '09:30:00',
            'new_clock_out' => '18:30:00',
            'comment' => '打刻漏れ修正申請',
        ]);

        ProposalBreak::create([
            'attendance_correct_request_id' => $pendingRequest->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $record2 = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-09',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        AttendanceCorrectRequest::create([
            'attendance_record_id' => $record2->id,
            'user_id' => $user->id,
            'approval_status' => '承認済み',
            'application_date' => '2026-12-10',
            'new_date' => '2026-12-09',
            'new_clock_in' => '09:00:00',
            'new_clock_out' => '18:00:00',
            'comment' => 'すでに承認済みの申請',
        ]);

        $this->actingAs($admin)->get('/stamp_correction_request/list')
            ->assertStatus(200)
            ->assertSee('承認待ち')
            ->assertSee('打刻漏れ修正申請')
            ->assertSee('承認済み')
            ->assertSee('すでに承認済みの申請');

        $this->actingAs($admin)->get('/stamp_correction_request/approve/' . $pendingRequest->id)
            ->assertStatus(200)
            ->assertSee('鈴木次郎')
            ->assertSee('09:30')
            ->assertSee('18:30')
            ->assertSee('12:00')
            ->assertSee('13:00')
            ->assertSee('打刻漏れ修正申請');

        $this->actingAs($admin)->post('/stamp_correction_request/approve/' . $pendingRequest->id)
            ->assertRedirect('/stamp_correction_request/approve/' . $pendingRequest->id);

        $this->assertDatabaseHas('attendance_correct_requests', [
            'id' => $pendingRequest->id,
            'approval_status' => '承認済み',
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $record1->id,
            'clock_in' => '09:30:00',
            'clock_out' => '18:30:00',
            'comment' => '打刻漏れ修正申請',
        ]);
    }
}
