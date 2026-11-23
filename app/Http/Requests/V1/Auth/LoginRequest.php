<?php

namespace App\Http\Requests\V1\Auth;

class LoginRequest extends CredentialsRequest
{
    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc'],
            'password' => ['bail', 'required', 'string', $this->validatePasswordBytes(...)],
        ];
    }
}
