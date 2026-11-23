<?php

namespace App\Http\Requests\V1\Events;

use App\Models\Event;

class StoreEventRequest extends EventMutationRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Event::class) ?? false;
    }

    protected function updating(): bool
    {
        return false;
    }
}
