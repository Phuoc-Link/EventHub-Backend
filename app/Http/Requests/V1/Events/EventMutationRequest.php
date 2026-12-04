<?php

namespace App\Http\Requests\V1\Events;

use App\Support\BusinessClock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class EventMutationRequest extends FormRequest
{
    abstract protected function updating(): bool;

    public function validationData(): array
    {
        // Gom trường JSON hoặc multipart cùng file tải lên để dùng chung bộ validation.
        $data = array_replace($this->isJson() ? $this->json()->all() : $this->request->all(), $this->allFiles());

        if (array_key_exists('version', $data)) {
            $data['version'] = $this->normalizeInteger($data['version']);
        }

        if (array_key_exists('schedules', $data)) {
            $data['schedules'] = $this->normalizeSchedules($data['schedules']);
        }

        return $data;
    }

    public function rules(): array
    {
        // Khi cập nhật, trường có thể được bỏ qua. Trường đã gửi phải có giá trị hợp lệ.
        $required = $this->updating() ? ['sometimes', 'required'] : ['required'];
        $scheduleKeys = 'date,start_time,end_time,location,google_place_id,capacity';
        if ($this->updating()) {
            $scheduleKeys = 'id,'.$scheduleKeys;
        }

        $rules = [
            'title' => [...$required, 'string', 'min:3', 'max:120'],
            'description' => [...$required, 'string', 'max:3000'],
            'schedules' => ['bail', ...$required, 'array', 'list', 'min:1', 'max:30'],
            'schedules.*' => ['required', 'array:'.$scheduleKeys],
            'schedules.*.date' => ['bail', 'required', 'string', 'date_format:d-m-Y', 'not_regex:/-0000$/D'],
            'schedules.*.start_time' => ['bail', 'required', 'string', 'date_format:H:i:s'],
            'schedules.*.end_time' => ['bail', 'required', 'string', 'date_format:H:i:s'],
            'schedules.*.location' => ['required', 'string', 'max:200'],
            'schedules.*.google_place_id' => Rule::forEach(fn (mixed $value): array => $value === null
                ? ['nullable']
                : ['bail', 'required', 'string', 'max:512', 'regex:/\A[^\p{Z}\p{C}]+\z/u']),
            'schedules.*.capacity' => ['required', 'integer:strict', 'between:1,1000'],
            'image' => ['bail', 'sometimes', 'required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
        ];

        if ($this->updating()) {
            $rules['version'] = ['required', 'integer:strict', 'min:1'];
            $rules['schedules.*.id'] = ['sometimes', 'required', 'integer:strict', 'min:1'];
            $rules['remove_image'] = $this->isMultipartPost()
                ? ['sometimes', 'required', 'string', 'regex:/\A[01]\z/']
                : ['sometimes', 'required', 'boolean:strict'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            // Xem phương thức HTTP gốc để nhận cả POST multipart có thêm _method=PATCH.
            $multipart = $this->isMultipartPost();
            $expectedJsonMethod = $this->updating() ? 'PATCH' : 'POST';

            if (! $multipart && ! ($this->getRealMethod() === $expectedJsonMethod && $this->isJson())) {
                $validator->errors()->add('payload', 'Hãy gửi JSON hoặc tải ảnh bằng POST multipart.');

                return;
            }

            $payload = $validator->getData();
            $allowedFields = $this->updating()
                ? ['version', 'title', 'description', 'schedules', 'image', 'remove_image']
                : ['title', 'description', 'schedules', 'image'];

            if ($multipart && $this->updating() && ($payload['_method'] ?? null) === 'PATCH') {
                $allowedFields[] = '_method';
            }

            foreach (array_diff(array_keys($payload), $allowedFields) as $field) {
                $validator->errors()->add($field, 'Trường này không được hỗ trợ.');
            }

            if ($this->updating() && array_intersect(array_keys($payload), ['title', 'description', 'schedules', 'image', 'remove_image']) === []) {
                $validator->errors()->add('payload', 'Hãy gửi ít nhất một trường cần cập nhật.');
            }

            $removeImage = $payload['remove_image'] ?? false;
            if (isset($payload['image']) && in_array($removeImage, [true, '1'], true)) {
                $validator->errors()->add('image', 'Chọn thay ảnh hoặc xóa ảnh bìa.');
            }
        }];
    }

    public function eventData(BusinessClock $clock): array
    {
        $data = $this->validated();

        // Đổi ngày sang dạng YYYY-MM-DD để service so sánh và lưu vào CSDL.
        if (isset($data['schedules'])) {
            foreach ($data['schedules'] as &$schedule) {
                $schedule['date'] = $clock->parseDate($schedule['date']);
            }
            unset($schedule);
        }

        if (isset($data['remove_image'])) {
            $data['remove_image'] = in_array($data['remove_image'], [true, '1'], true);
        }

        return $data;
    }

    private function normalizeSchedules(mixed $value): mixed
    {
        if ($this->isMultipartPost()) {
            // Trong multipart, schedules là một trường văn bản chứa mảng JSON.
            $entries = is_string($value) ? json_decode($value) : null;
        } else {
            // Đọc JSON gốc để phân biệt mảng với object có các khóa dạng số.
            $entries = json_decode($this->getContent())->schedules ?? null;
        }

        if (! is_array($entries)) {
            return null;
        }

        $schedules = [];
        foreach ($entries as $index => $entry) {
            if (! is_object($entry)) {
                $schedules[] = null;

                continue;
            }

            $schedule = $this->isMultipartPost() ? (array) $entry : $value[$index];
            foreach (['id', 'capacity'] as $field) {
                if (array_key_exists($field, $schedule)) {
                    $schedule[$field] = $this->normalizeInteger($schedule[$field]);
                }
            }
            if (is_string($schedule['location'] ?? null)) {
                $schedule['location'] = Str::trim($schedule['location']);
            }
            if (property_exists($entry, 'google_place_id')) {
                // Dùng mã gốc để JSON và multipart cùng từ chối mã rỗng hoặc có khoảng trắng.
                $schedule['google_place_id'] = $entry->google_place_id;
            }

            $schedules[] = $schedule;
        }

        return $schedules;
    }

    private function normalizeInteger(mixed $value): mixed
    {
        if (is_string($value) && ($integer = filter_var($value, FILTER_VALIDATE_INT)) !== false) {
            return $integer;
        }

        return $value;
    }

    private function isMultipartPost(): bool
    {
        $contentType = explode(';', $this->headers->get('Content-Type', ''), 2)[0];

        return $this->getRealMethod() === 'POST' && strtolower(trim($contentType)) === 'multipart/form-data';
    }
}
