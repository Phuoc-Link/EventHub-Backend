<?php

namespace App\Policies;

use App\Models\Schedule;
use App\Models\User;

class SchedulePolicy
{
    /**
     * Chỉ chủ sự kiện được xem họ tên và email của người đăng ký buổi.
     */
    public function viewParticipants(User $user, Schedule $schedule): bool
    {
        return $schedule->event?->creator_id === $user->getKey();
    }
}
