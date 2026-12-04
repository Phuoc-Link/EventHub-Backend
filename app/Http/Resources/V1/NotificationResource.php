<?php

namespace App\Http\Resources\V1;

use App\Models\Notification;
use App\Support\BusinessClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Notification */
class NotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $clock = app(BusinessClock::class);

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'message' => $this->message,
            'schedule_id' => $this->schedule_id,
            // Lấy mã sự kiện từ buổi khi buổi vẫn còn trong hệ thống.
            'event_id' => $this->schedule?->event_id,
            'created_at' => $clock->formatTimestamp($this->created_at),
            'read_at' => $clock->formatTimestamp($this->read_at),
        ];
    }
}
