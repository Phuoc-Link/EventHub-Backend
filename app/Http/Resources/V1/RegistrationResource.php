<?php

namespace App\Http\Resources\V1;

use App\Enums\RegistrationStatus;
use App\Models\Registration;
use App\Support\BusinessClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Registration */
class RegistrationResource extends JsonResource
{
    /**
     * Trả trạng thái đăng ký và các mốc thời gian theo giờ Việt Nam.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $clock = app(BusinessClock::class);
        $status = $this->cancelled_at === null ? RegistrationStatus::Registered : RegistrationStatus::Cancelled;

        return [
            'id' => $this->id,
            'schedule_id' => $this->schedule_id,
            'status' => $status->value,
            'registered_at' => $clock->formatTimestamp($this->registered_at),
            'cancelled_at' => $clock->formatTimestamp($this->cancelled_at),
        ];
    }
}
