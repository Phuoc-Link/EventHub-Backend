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

        // Đăng ký và đăng nhập dùng cùng dạng email để lưu, tra cứu và đếm lần nhập sai.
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

            // Danh sách trường hợp lệ được khai báo riêng cho đăng ký và đăng nhập.
            foreach (array_keys(array_diff_key($this->all(), $this->rules())) as $field) {
                $validator->errors()->add($field, 'Trường này không được hỗ trợ.');
            }
        }];
    }

    protected function validatePasswordBytes(string $attribute, string $value, Closure $fail): void
    {
        // Kiểm tra giới hạn theo byte và từ chối mật khẩu có byte NUL trước khi gọi bcrypt.
        if (strlen($value) > 72) {
            $fail('Mật khẩu không được dài quá 72 byte.');
        } elseif (str_contains($value, "\0")) {
            $fail('Mật khẩu chứa ký tự không hợp lệ.');
        }
    }
}
