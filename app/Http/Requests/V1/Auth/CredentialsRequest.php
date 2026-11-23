<?php

namespace App\Http\Requests\V1\Auth;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class CredentialsRequest extends FormRequest
{
    public function validationData(): array
    {
        return $this->json()->all();
    }

    protected function prepareForValidation(): void
    {
        $email = $this->json('email');

        if (is_string($email)) {
            $this->json()->set('email', mb_strtolower(trim($email)));
        }
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->isJson()) {
                $validator->errors()->add('body', 'Nội dung yêu cầu phải dùng định dạng JSON.');
            }

            foreach (array_keys(array_diff_key($this->all(), $this->rules())) as $field) {
                $validator->errors()->add($field, 'Trường này không được hỗ trợ.');
            }
        }];
    }

    protected function validatePasswordBytes(string $attribute, string $value, Closure $fail): void
    {
        if (strlen($value) > 72) {
            $fail('Mật khẩu không được dài quá 72 byte.');
        } elseif (str_contains($value, "\0")) {
            $fail('Mật khẩu chứa ký tự không hợp lệ.');
        }
    }
}
