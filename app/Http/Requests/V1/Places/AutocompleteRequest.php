<?php

namespace App\Http\Requests\V1\Places;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AutocompleteRequest extends FormRequest
{
    public function validationData(): array
    {
        return $this->isJson() ? $this->json()->all() : [];
    }

    public function rules(): array
    {
        return ['query' => ['required', 'string', 'min:3', 'max:200']];
    }

    public function attributes(): array
    {
        return ['query' => 'từ khóa tìm địa điểm'];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_diff(array_keys($validator->getData()), ['query']) as $field) {
                $validator->errors()->add((string) $field, 'Trường này không được hỗ trợ.');
            }
        }];
    }
}
