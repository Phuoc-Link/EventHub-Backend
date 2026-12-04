<?php

namespace App\Services;

use App\Http\Responses\ApiResponse;
use App\Models\Notification;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class NotificationReadService
{
    public function __construct(private readonly BusinessClock $clock) {}

    /** @return LengthAwarePaginator<int, Notification> */
    public function paginate(User $recipient, int $page): LengthAwarePaginator
    {
        return $this->forRecipient($recipient)
            ->with('schedule:id,event_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(ApiResponse::PER_PAGE, page: $page);
    }

    public function unreadCount(User $recipient): int
    {
        return $this->forRecipient($recipient)->whereNull('read_at')->count();
    }

    public function markAllRead(User $recipient): int
    {
        $this->forRecipient($recipient)->whereNull('read_at')->update(['read_at' => $this->clock->now()->utc()]);

        return $this->unreadCount($recipient);
    }

    public function markRead(User $recipient, string $id): Notification
    {
        $query = $this->forRecipient($recipient)->whereKey($id);

        // Điều kiện trong UPDATE giữ giờ đọc đầu tiên khi nhiều yêu cầu đến cùng lúc.
        (clone $query)->whereNull('read_at')->update(['read_at' => $this->clock->now()->utc()]);

        $notification = $query->with('schedule:id,event_id')->first();
        abort_if($notification === null, 404);

        return $notification;
    }

    /** @return Builder<Notification> */
    private function forRecipient(User $recipient): Builder
    {
        return Notification::query()->where('recipient_id', $recipient->id);
    }
}
