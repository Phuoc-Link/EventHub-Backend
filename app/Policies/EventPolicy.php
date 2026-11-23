<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    /**
     * Tài khoản đã đăng nhập được xem danh sách sự kiện.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Tài khoản đã đăng nhập được xem chi tiết, kể cả sự kiện đã hủy hoặc kết thúc.
     */
    public function view(User $user, Event $event): bool
    {
        return true;
    }

    /**
     * Tài khoản đã đăng nhập được tạo sự kiện của mình.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Chủ sự kiện có quyền cập nhật và hủy. Service kiểm tra điều kiện của từng thao tác.
     */
    public function update(User $user, Event $event): bool
    {
        return $event->creator_id === $user->getKey();
    }

    /**
     * Chủ có quyền yêu cầu xóa. Service kiểm tra trạng thái sự kiện và các đăng ký.
     */
    public function delete(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Event $event): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Event $event): bool
    {
        return false;
    }
}
