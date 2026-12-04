<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Places\AutocompleteRequest;
use App\Http\Responses\ApiResponse;
use App\Services\GooglePlacesService;
use Illuminate\Http\JsonResponse;

class PlaceAutocompleteController extends Controller
{
    public function __invoke(AutocompleteRequest $request, GooglePlacesService $places): JsonResponse
    {
        $suggestions = $places->autocomplete($request->validated('query'));
        if ($suggestions === null) {
            return ApiResponse::error(
                'PLACES_UNAVAILABLE',
                'Chưa tìm được địa điểm trên Google Maps. Bạn có thể nhập địa điểm trực tiếp.',
                503,
            )->header('Cache-Control', 'no-store');
        }

        return ApiResponse::success($suggestions)->header('Cache-Control', 'no-store');
    }
}
