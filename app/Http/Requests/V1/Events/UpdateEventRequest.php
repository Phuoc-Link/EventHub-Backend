<?php

namespace App\Http\Requests\V1\Events;

use App\Enums\EventStatus;
use App\Http\Requests\V1\ActionPayload;
use Illuminate\Validation\Validator;

class UpdateEventRequest extends EventMutationRequest
{
    public function isCancellation(): bool
    {
        // Chỉ dùng status trong body để chọn thao tác. Query string không thay đổi hành vi.
        $body = $this->isJson() ? $this->json() : $this->request;

        return $body->has('status') || $this->files->has('status');
    }

    public function rules(): array
    {
        return $this->isCancellation() ? [] : parent::rules();
    }

    public function after(): array
    {
        if (! $this->isCancellation()) {
            return parent::after();
        }

        return [fn (Validator $validator) => ActionPayload::requireStatus($this, $validator, EventStatus::Cancelled->value)];
    }

    protected function updating(): bool
    {
        return true;
    }
}
