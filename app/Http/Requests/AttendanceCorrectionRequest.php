<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

class AttendanceCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $breakIns = $this->input('new_break_in', []);
        $breakOuts = $this->input('new_break_out', []);

        foreach ($this->all() as $key => $value) {
            if (preg_match('/^new_break_in(\d+)$/', $key, $matches)) {
                $breakIns[$matches[1]] = $value;
            }
            if (preg_match('/^new_break_out(\d+)$/', $key, $matches)) {
                $breakOuts[$matches[1]] = $value;
            }
        }

        $this->merge([
            'new_break_in' => $breakIns,
            'new_break_out' => $breakOuts,
        ]);
    }

    public function rules(): array
    {
        return [
            'new_date' => ['nullable', 'string'],
            'new_clock_in' => ['required', 'date_format:H:i'],
            'new_clock_out' => ['required', 'date_format:H:i'],
            'new_break_in' => ['nullable', 'array'],
            'new_break_in.*' => ['nullable', 'date_format:H:i'],
            'new_break_out' => ['nullable', 'array'],
            'new_break_out.*' => ['nullable', 'date_format:H:i'],
            'comment' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'new_clock_in.required' => '出勤時間もしくは退勤時間が不適切な値です',
            'new_clock_in.date_format' => '出勤時間もしくは退勤時間が不適切な値です',
            'new_clock_out.required' => '出勤時間もしくは退勤時間が不適切な値です',
            'new_clock_out.date_format' => '出勤時間もしくは退勤時間が不適切な値です',
            'new_break_in.*.date_format' => '休憩時間が不適切な値です',
            'new_break_out.*.date_format' => '休憩時間もしくは退勤時間が不適切な値です',
            'comment.required' => '備考を記入してください',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->any()) {
                return;
            }

            $clockIn = Carbon::createFromFormat('H:i', $this->input('new_clock_in'));
            $clockOut = Carbon::createFromFormat('H:i', $this->input('new_clock_out'));

            // 1. 出勤時間 >= 退勤時間 の場合
            if ($clockIn->gte($clockOut)) {
                $validator->errors()->add('new_clock_in', '出勤時間もしくは退勤時間が不適切な値です');
                return;
            }

            // 2. 休憩時間の前後・範囲チェック
            $breakIns = $this->input('new_break_in', []);
            $breakOuts = $this->input('new_break_out', []);

            foreach ($breakIns as $index => $inStr) {
                $outStr = $breakOuts[$index] ?? null;

                // 両方空欄の枠（予備の追加枠など）はスキップ
                if (empty($inStr) && empty($outStr)) {
                    continue;
                }

                // 片方だけ入力されている場合
                if (empty($inStr) || empty($outStr)) {
                    $validator->errors()->add("new_break_in.$index", '休憩時間が不適切な値です');
                    continue;
                }

                $breakIn = Carbon::createFromFormat('H:i', $inStr);
                $breakOut = Carbon::createFromFormat('H:i', $outStr);

                // 休憩開始が出勤前、または退勤後の場合
                if ($breakIn->lt($clockIn) || $breakIn->gt($clockOut)) {
                    $validator->errors()->add("new_break_in.$index", '休憩時間が不適切な値です');
                }

                // 休憩終了が退勤後、または休憩開始より前（同時刻含む）の場合
                if ($breakOut->gt($clockOut) || $breakOut->lte($breakIn)) {
                    $validator->errors()->add("new_break_out.$index", '休憩時間もしくは退勤時間が不適切な値です');
                }
            }
        });
    }
}
