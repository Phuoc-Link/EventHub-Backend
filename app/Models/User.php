<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $attributes = [
        'role' => UserRole::User->value,
    ];

    /**
     * Chỉ cho phép gán các trường đăng ký này qua mảng dữ liệu.
     *
     * @var list<string>
     */
    protected $fillable = [
        'full_name',
        'email',
        'password',
    ];

    /**
     * Ẩn dữ liệu xác thực khi mô hình được chuyển sang mảng hoặc JSON.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Eloquent băm mật khẩu khi gán và đọc role dưới dạng enum.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }
}
