<?php

namespace App\Http\Requests\V1\Events;

use App\Http\Requests\V1\ActionPayload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DeleteEventRequest extends FormRequest
{
    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [fn (Validator $validator) => ActionPayload::requireEmpty($this, $validator)];
    }
}
