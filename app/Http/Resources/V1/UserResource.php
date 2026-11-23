<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin User */
class UserResource extends JsonResource
{
    /**
     * Dùng cùng một cấu trúc hồ sơ cho đăng ký, đăng nhập và /me.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'role' => $this->role->value,
            // Đổi đường dẫn lưu trữ trong CSDL thành URL mà ứng dụng có thể tải.
            'avatar_url' => $this->avatar_url === null
                ? null
                : url(Storage::disk(config('filesystems.image_disk'))->url($this->avatar_url)),
            'address' => $this->address,
        ];
    }
}
