<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use Carbon\Carbon;

class UsersTableSeeder extends Seeder
{
    public function run(): void
    {

        User::create([
            'name' => '一般 ユーザー1',
            'email' => 'user1@example.com',
            'email_verified_at' => Carbon::now(),
            'password' => Hash::make('password'),
            'admin_status' => false,
            'attendance_status' => '勤務外',
        ]);


        User::create([
            'name' => '一般 ユーザー2',
            'email' => 'user2@example.com',
            'email_verified_at' => Carbon::now(),
            'password' => Hash::make('password'),
            'admin_status' => false,
            'attendance_status' => '勤務外',
        ]);


        User::create([
            'name' => '管理者 ユーザー3',
            'email' => 'user3@example.com',
            'email_verified_at' => Carbon::now(),
            'password' => Hash::make('password'),
            'admin_status' => true,
            'attendance_status' => '勤務外',
        ]);
    }
}
