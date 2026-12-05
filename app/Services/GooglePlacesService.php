<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GooglePlacesService
{
    private const PHOTON_URL = 'https://photon.komoot.io/api/';

    /** @return list<array{place_id: string, main_text: string, secondary_text: string}>|null */
    public function autocomplete(string $query): ?array
    {
        try {
            $response = Http::acceptJson()
                ->withHeaders(['User-Agent' => 'EventHub-Project/1.0'])
                ->connectTimeout(3)
                ->timeout(6)
                ->withoutRedirecting()
                ->get(self::PHOTON_URL, [
                    'q' => $query,
                    'limit' => 5,
                    // Ưu tiên kết quả gần khu vực Cần Thơ (vẫn tìm được toàn quốc/thế giới)
                    'lat' => 10.0302,
                    'lon' => 105.7720,
                ]);
        } catch (ConnectionException) {
            return null;
        }

        $body = $response->json();
        if (! $response->successful() || ! is_array($body)) {
            return null;
        }

        $features = $body['features'] ?? [];
        if (! is_array($features) || ! array_is_list($features)) {
            return null;
        }

        $results = [];
        foreach ($features as $feature) {
            $props = $feature['properties'] ?? [];
            $coords = $feature['geometry']['coordinates'] ?? [];

            if (! is_array($props)) {
                continue;
            }

            $mainText = $props['name']
                ?? $props['street']
                ?? $props['district']
                ?? null;

            if (! is_string($mainText) || trim($mainText) === '') {
                continue;
            }

            $secondaryParts = array_filter([
                $props['street'] ?? null,
                $props['district'] ?? null,
                $props['city'] ?? $props['county'] ?? null,
                $props['state'] ?? null,
                $props['country'] ?? null,
            ], fn($v) => is_string($v) && trim($v) !== '' && $v !== $mainText);

            // Lưu tọa độ dạng "osm:lat,lng" vào place_id để Flutter dùng vẽ bản đồ luôn
            $lon = $coords[0] ?? null;
            $lat = $coords[1] ?? null;
            if (is_numeric($lat) && is_numeric($lon)) {
                $placeId = "osm:{$lat},{$lon}";
            } else {
                $osmId = $props['osm_id'] ?? null;
                if (! is_scalar($osmId) || (string) $osmId === '') {
                    continue;
                }
                $placeId = 'osm:' . (string) $osmId;
            }

            $results[] = [
                'place_id' => $placeId,
                'main_text' => trim($mainText),
                'secondary_text' => implode(', ', array_unique($secondaryParts)),
            ];

            if (count($results) === 5) {
                break;
            }
        }

        return $results;
    }
}
