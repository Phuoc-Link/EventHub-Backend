<?php

namespace App\Http\Requests\V1\Events;

class UpdateEventRequest extends EventMutationRequest
{
    protected function updating(): bool
    {
        return true;
    }
}
