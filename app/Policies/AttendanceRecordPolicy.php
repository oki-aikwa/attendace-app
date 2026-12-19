<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class AttendanceRecordPolicy
{
    use HandlesAuthorization;

    /**
     * 管理者はすべての操作を許可する
     *
     * @param User $user
     * @param string $ability
     * @return bool|null
     */
    public function before(User $user, string $ability): ?bool
    {
        if ((int) $user->admin_status === 1) {
            return true;
        }

        return null;
    }

    /**
     * 勤怠レコードの更新認可を判定する
     *
     * @param User $user
     * @param AttendanceRecord $attendanceRecord
     * @return bool
     */
    public function update(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id;
    }

    /**
     * 勤怠レコードの削除認可を判定する
     *
     * @param User $user
     * @param AttendanceRecord $attendanceRecord
     * @return bool
     */
    public function delete(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id;
    }
}
