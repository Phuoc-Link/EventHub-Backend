<?php

namespace App\Http\Requests\V1\Registrations;

use App\Enums\RegistrationStatus;
use App\Http\Requests\V1\ActionPayload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RegistrationMutationRequest extends FormRequest
{
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->isMethod('patch')) {
                ActionPayload::requireStatus($this, $validator, RegistrationStatus::Cancelled->value);
            } else {
                ActionPayload::requireEmpty($this, $validator);
            }
        }];
    }
}
