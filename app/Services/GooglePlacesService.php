<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GooglePlacesService
{
    private const AUTOCOMPLETE_URL = 'https://places.googleapis.com/v1/places:autocomplete';

    private const FIELD_MASK = 'suggestions.placePrediction.placeId,'
        .'suggestions.placePrediction.structuredFormat.mainText.text,'
        .'suggestions.placePrediction.structuredFormat.secondaryText.text';

    /** @return list<array{place_id: string, main_text: string, secondary_text: string}>|null */
    public function autocomplete(string $query): ?array
    {
        $key = config('services.google_places.key');
        if (! is_string($key) || trim($key) === '' || preg_match('/\s/', trim($key)) === 1) {
            return null;
        }

        try {
            // Không tự gọi lại khi lỗi để tránh tính thêm lượt truy vấn.
            $response = Http::acceptJson()
                ->withHeaders(['X-Goog-Api-Key' => trim($key), 'X-Goog-FieldMask' => self::FIELD_MASK])
                ->connectTimeout(2)
                ->timeout(4)
                ->withoutRedirecting()
                ->post(self::AUTOCOMPLETE_URL, ['input' => $query, 'languageCode' => 'vi', 'regionCode' => 'vn']);
        } catch (ConnectionException) {
            return null;
        }

        $body = $response->json();
        if (! $response->successful() || ! is_array($body)) {
            return null;
        }

        // Google có thể bỏ mảng suggestions khi tìm kiếm không có kết quả.
        $suggestions = $body['suggestions'] ?? [];
        if (! is_array($suggestions) || ! array_is_list($suggestions)) {
            return null;
        }

        $results = [];
        foreach ($suggestions as $suggestion) {
            $placeId = data_get($suggestion, 'placePrediction.placeId');
            $mainText = data_get($suggestion, 'placePrediction.structuredFormat.mainText.text');
            $secondaryText = data_get($suggestion, 'placePrediction.structuredFormat.secondaryText.text');
            if (! is_string($placeId) || $placeId === '' || ! is_string($mainText) || trim($mainText) === '') {
                continue;
            }

            $results[] = [
                'place_id' => $placeId,
                'main_text' => $mainText,
                'secondary_text' => is_string($secondaryText) ? $secondaryText : '',
            ];
            if (count($results) === 5) {
                break;
            }
        }

        return $results;
    }
}
