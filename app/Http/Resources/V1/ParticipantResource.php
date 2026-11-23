<?php

namespace App\Http\Resources\V1;

use App\Models\Registration;
use App\Support\BusinessClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Registration */
class ParticipantResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => [
                'id' => $this->user->id,
                'full_name' => $this->user->full_name,
                'email' => $this->user->email,
            ],
            'registered_at' => app(BusinessClock::class)->formatTimestamp($this->registered_at),
        ];
    }
}
