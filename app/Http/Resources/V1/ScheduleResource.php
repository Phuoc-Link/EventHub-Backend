<?php

namespace App\Http\Resources\V1;

use App\Enums\ScheduleStatus;
use App\Models\Schedule;
use App\Support\BusinessClock;
use App\Support\EventState;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Schedule */
class ScheduleResource extends JsonResource
{
    public function __construct(
        Schedule $resource,
        private readonly ScheduleStatus $status,
        private readonly bool $viewerMayJoinEvent,
        private readonly bool $eventCancelled,
    ) {
        parent::__construct($resource);
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $registration = $this->registrations->first();
        $registered = $registration !== null && $registration->cancelled_at === null;
        $registeredCount = (int) $this->registered_count;

        return [
            'id' => $this->id,
            'date' => app(BusinessClock::class)->formatDate($this->date),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'location' => $this->location,
            'capacity' => $this->capacity,
            'registered_count' => $registeredCount,
            'remaining_slots' => $this->capacity - $registeredCount,
            'status' => $this->status->value,
            'my_registration' => $registration === null ? null : RegistrationResource::make($registration)->resolve($request),
            'can_register' => $this->viewerMayJoinEvent && ! $registered && $this->status === ScheduleStatus::OpenForRegistration,
            'can_cancel_registration' => $registered && ($this->eventCancelled || app(EventState::class)->isScheduleEditable($this->status)),
        ];
    }
}
