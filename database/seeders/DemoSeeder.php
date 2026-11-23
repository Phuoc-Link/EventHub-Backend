<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Chỉ tạo tài khoản demo ở môi trường local hoặc testing.');
        }

        $accounts = [
            'owner@eventhub.test' => 'Chủ sự kiện mẫu',
            'user1@eventhub.test' => 'Người tham gia mẫu 1',
            'user2@eventhub.test' => 'Người tham gia mẫu 2',
        ];

        // Tìm theo email để chạy seed nhiều lần vẫn giữ hồ sơ và mật khẩu hiện có.
        foreach ($accounts as $email => $fullName) {
            User::query()->firstOrCreate(
                ['email' => $email],
                ['full_name' => $fullName, 'password' => 'password123'],
            );
        }
    }
}
