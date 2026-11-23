<?php

namespace App\Http\Requests\V1;

use Illuminate\Http\Request;
use Illuminate\Validation\Validator;
use stdClass;

final class ActionPayload
{
    public static function requireStatus(Request $request, Validator $validator, string $status): void
    {
        if ($request->getRealMethod() !== 'PATCH' || ! $request->isJson()) {
            $validator->errors()->add('status', 'Hãy gửi trạng thái bằng PATCH với nội dung JSON.');

            return;
        }

        // Đọc JSON gốc để kiểm tra đúng kiểu object và giữ nguyên mã trạng thái client gửi.
        $payload = json_decode($request->getContent());
        if (! $payload instanceof stdClass || ($payload->status ?? null) !== $status) {
            $validator->errors()->add('status', "Trạng thái phải là $status.");
        }

        $fields = $payload instanceof stdClass ? (array) $payload : [];
        unset($fields['status']);
        self::rejectFields($validator, array_replace($fields, $request->allFiles()));
    }

    public static function requireEmpty(Request $request, Validator $validator): void
    {
        if ($request->getRealMethod() !== $request->method()) {
            $validator->errors()->add('payload', 'Hãy gửi đúng phương thức HTTP cho thao tác này.');

            return;
        }

        $fields = array_replace($request->request->all(), $request->allFiles());
        $content = $request->getContent();
        if ($request->isJson() && trim($content) !== '') {
            // Chấp nhận {} hoặc [] vì đều không có trường. Giá trị đơn hay JSON lỗi không được xem là body rỗng.
            $payload = json_decode($content);
            if (! is_array($payload) && ! $payload instanceof stdClass) {
                $validator->errors()->add('payload', 'Thao tác này không nhận nội dung yêu cầu.');

                return;
            }

            $fields = array_replace($fields, (array) $payload);
        } elseif (trim($content) !== '' && $fields === []) {
            $validator->errors()->add('payload', 'Thao tác này không nhận nội dung yêu cầu.');
        }

        self::rejectFields($validator, $fields);
    }

    private static function rejectFields(Validator $validator, array $fields): void
    {
        foreach (array_keys($fields) as $field) {
            $validator->errors()->add(is_int($field) ? 'payload' : $field, 'Trường này không được hỗ trợ.');
        }
    }
}
