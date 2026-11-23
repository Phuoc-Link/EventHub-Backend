<?php

namespace App\Http\Requests\V1\Events;

use App\Enums\EventStatus;
use App\Support\BusinessClock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ListEventsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::enum(EventStatus::class)],
            'start_date' => ['bail', 'sometimes', 'required', 'string', 'date_format:d-m-Y', 'not_regex:/-0000$/D'],
            'end_date' => ['bail', 'sometimes', 'required', 'string', 'date_format:d-m-Y', 'not_regex:/-0000$/D'],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }

    public function after(BusinessClock $clock): array
    {
        return [function (Validator $validator) use ($clock): void {
            // Hai đầu khoảng lọc đều tùy chọn. Chỉ so sánh khi cả hai ngày hợp lệ.
            $filters = $validator->getData();
            if (! isset($filters['start_date'], $filters['end_date']) || $validator->errors()->hasAny(['start_date', 'end_date'])) {
                return;
            }

            if ($clock->parseDate($filters['start_date']) > $clock->parseDate($filters['end_date'])) {
                $validator->errors()->add('end_date', 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.');
            }
        }];
    }

    public function filters(BusinessClock $clock): array
    {
        $filters = $this->validated();

        foreach (['start_date', 'end_date'] as $field) {
            if (isset($filters[$field])) {
                $filters[$field] = $clock->parseDate($filters[$field]);
            }
        }

        $filters['page'] = (int) ($filters['page'] ?? 1);

        return $filters;
    }
}
