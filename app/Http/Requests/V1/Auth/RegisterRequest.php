<?php

namespace App\Http\Requests\V1\Auth;

use Illuminate\Validation\Rule;

class RegisterRequest extends CredentialsRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $name = $this->json('full_name');

        if (is_string($name)) {
            $this->json()->set('full_name', trim($name));
        }
    }

    public function rules(): array
    {
        return [
            'full_name' => ['bail', 'required', 'string', 'min:2', 'max:100'],
            'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc', Rule::unique('users')],
            'password' => ['bail', 'required', 'string', 'min:8', $this->validatePasswordBytes(...), 'confirmed'],
            'password_confirmation' => ['bail', 'required', 'string'],
        ];
    }
}
