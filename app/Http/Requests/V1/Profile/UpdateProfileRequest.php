<?php

namespace App\Http\Requests\V1\Profile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('update', $user);
    }

    public function validationData(): array
    {
        // Gộp các trường văn bản và file để dùng cùng bộ kiểm tra cho cả hai kiểu gửi.
        $body = $this->isJson() ? $this->json()->all() : $this->request->all();

        return array_replace($body, $this->allFiles());
    }

    public function rules(): array
    {
        // Cập nhật từng phần. Địa chỉ có thể gửi null để xóa giá trị cũ.
        return [
            'full_name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'avatar' => ['sometimes', 'required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
            'remove_avatar' => $this->isMultipartPost()
                ? ['sometimes', 'required', 'string', 'regex:/\A[01]\z/']
                : ['sometimes', 'required', 'boolean:strict'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $multipart = $this->isMultipartPost();
            if (! $multipart && ! ($this->getRealMethod() === 'PATCH' && $this->isJson())) {
                $validator->errors()->add('payload', 'Hãy gửi JSON bằng PATCH hoặc dữ liệu multipart bằng POST.');

                return;
            }

            $fields = array_keys($validator->getData());
            $profileFields = array_keys($this->rules());
            if (array_intersect($fields, $profileFields) === []) {
                $validator->errors()->add('payload', 'Hãy gửi ít nhất một trường cần cập nhật.');
            }

            if ($multipart && $this->request->get('_method') === 'PATCH') {
                // _method là trường của multipart để Laravel nhận yêu cầu dưới dạng PATCH.
                $profileFields[] = '_method';
            }

            foreach (array_diff($fields, $profileFields) as $field) {
                $validator->errors()->add($field, 'Trường này không được phép cập nhật.');
            }

            $removeAvatar = $validator->getData()['remove_avatar'] ?? false;
            if (in_array('avatar', $fields, true) && ($multipart ? $removeAvatar === '1' : $removeAvatar === true)) {
                $validator->errors()->add('avatar', 'Chọn thay ảnh hoặc xóa ảnh đại diện.');
            }
        }];
    }

    private function isMultipartPost(): bool
    {
        $contentType = explode(';', $this->headers->get('Content-Type', ''), 2)[0];

        return $this->getRealMethod() === 'POST' && strtolower(trim($contentType)) === 'multipart/form-data';
    }
}
