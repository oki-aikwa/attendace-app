<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Requests\Api\V1\StoreAttendanceRecordRequest;
use App\Http\Requests\Api\V1\UpdateAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AttendanceRecordController extends Controller
{
    /**
     * 勤怠一覧を取得する（検索・絞り込み・ページネーション対応）
     *
     * @param IndexAttendanceRecordRequest $request
     * @return AnonymousResourceCollection
     */
    public function index(IndexAttendanceRecordRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 20);

        $records = AttendanceRecord::with(['user', 'breaks'])
            ->when(isset($validated['user_id']), function (Builder $query) use ($validated): void {
                $query->where('user_id', $validated['user_id']);
            })
            ->when(isset($validated['date']), function (Builder $query) use ($validated): void {
                $query->whereDate('date', $validated['date']);
            })
            ->when(isset($validated['month']), function (Builder $query) use ($validated): void {
                [$year, $month] = explode('-', $validated['month']);
                $query->whereYear('date', $year)->whereMonth('date', $month);
            })
            ->latest('date')
            ->paginate($perPage);

        return AttendanceRecordResource::collection($records);
    }

    /**
     * 指定IDの勤怠詳細を取得する
     *
     * @param AttendanceRecord $attendanceRecord
     * @return AttendanceRecordResource
     */
    public function show(AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        $attendanceRecord->load(['user', 'breaks', 'attendanceCorrectRequests']);

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * 勤怠レコードを新規登録する
     *
     * @param StoreAttendanceRecordRequest $request
     * @return JsonResponse
     */
    public function store(StoreAttendanceRecordRequest $request): JsonResponse
    {
        $attendanceRecord = $request->user()
            ->attendanceRecords()
            ->create($request->validated());

        $attendanceRecord->load(['user', 'breaks']);

        return (new AttendanceRecordResource($attendanceRecord))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * 指定IDの勤怠レコードを更新する
     *
     * @param UpdateAttendanceRecordRequest $request
     * @param AttendanceRecord $attendanceRecord
     * @return AttendanceRecordResource
     */
    public function update(UpdateAttendanceRecordRequest $request, AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        $this->authorize('update', $attendanceRecord);

        $attendanceRecord->update($request->validated());
        $attendanceRecord->load(['user', 'breaks']);

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * 指定IDの勤怠レコードを削除する
     *
     * @param AttendanceRecord $attendanceRecord
     * @return Response
     */
    public function destroy(AttendanceRecord $attendanceRecord): Response
    {
        $this->authorize('delete', $attendanceRecord);

        $attendanceRecord->delete();

        return response()->noContent();
    }
}
