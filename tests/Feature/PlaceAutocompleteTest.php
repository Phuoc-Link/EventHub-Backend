<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlaceAutocompleteTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/v1/places/autocomplete';

    private const GOOGLE_URL = 'https://places.googleapis.com/v1/places:autocomplete';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.google_places.key' => 'test-api-key']);
        Http::preventStrayRequests();
    }

    public function test_authentication_and_query_validation_run_before_the_google_request(): void
    {
        Http::fake();

        $this->postJson(self::PATH, ['query' => 'Nhà văn hóa'])->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->postJson(self::PATH, ['query' => '  Ám  '])
            ->assertUnprocessable()->assertJsonValidationErrors('query');
        $this->postJson(self::PATH, ['query' => str_repeat('a', 201)])
            ->assertUnprocessable()->assertJsonValidationErrors('query');
        $this->postJson(self::PATH, ['query' => 'Nhà văn hóa', 'languageCode' => 'en'])
            ->assertUnprocessable()->assertJsonValidationErrors('languageCode');

        Http::assertNothingSent();
    }

    public function test_it_sends_only_search_fields_and_returns_up_to_five_suggestions(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $suggestions = [];
        foreach (range(1, 6) as $index) {
            $prediction = [
                'placeId' => "ChIJ-example-$index",
                'structuredFormat' => ['mainText' => ['text' => "Nhà văn hóa $index"]],
                'location' => ['latitude' => 10.0, 'longitude' => 106.0],
            ];
            if ($index === 1) {
                $prediction['structuredFormat']['secondaryText'] = ['text' => 'Cần Thơ'];
            }
            $suggestions[] = ['placePrediction' => $prediction];
        }
        $suggestions = [['queryPrediction' => ['text' => ['text' => 'Gợi ý tìm kiếm']]], ...$suggestions];
        Http::fake([self::GOOGLE_URL => Http::response(['suggestions' => $suggestions])]);

        $response = $this->postJson(self::PATH, ['query' => '  Nhà văn hóa  '])
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0', [
                'place_id' => 'ChIJ-example-1',
                'main_text' => 'Nhà văn hóa 1',
                'secondary_text' => 'Cần Thơ',
            ])
            ->assertJsonPath('data.1.secondary_text', '')
            ->assertJsonMissingPath('data.0.location');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));

        Http::assertSent(fn (Request $request) => $request->url() === self::GOOGLE_URL
            && $request->method() === 'POST'
            && ! $request->hasHeader('Authorization')
            && $request->hasHeader('X-Goog-Api-Key', 'test-api-key')
            && $request->hasHeader('X-Goog-FieldMask', 'suggestions.placePrediction.placeId,suggestions.placePrediction.structuredFormat.mainText.text,suggestions.placePrediction.structuredFormat.secondaryText.text')
            && $request->data() === ['input' => 'Nhà văn hóa', 'languageCode' => 'vi', 'regionCode' => 'vn']);
        Http::assertSentCount(1);
    }

    public function test_no_matching_places_returns_an_empty_list(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Http::fake([self::GOOGLE_URL => Http::response('{}')]);

        $this->postJson(self::PATH, ['query' => 'Nhà văn hóa'])
            ->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_missing_api_key_supports_manual_entry_without_calling_google(): void
    {
        Sanctum::actingAs(User::factory()->create());
        config(['services.google_places.key' => null]);
        Http::fake();

        $this->postJson(self::PATH, ['query' => 'Nhà văn hóa'])
            ->assertServiceUnavailable()->assertJsonPath('code', 'PLACES_UNAVAILABLE');

        Http::assertNothingSent();
    }

    public function test_upstream_http_failure_does_not_expose_google_details_or_retry(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Http::fake([self::GOOGLE_URL => Http::response(['error' => ['message' => 'test-api-key']], 403)]);

        $this->postJson(self::PATH, ['query' => 'Nhà văn hóa'])
            ->assertServiceUnavailable()
            ->assertJsonPath('code', 'PLACES_UNAVAILABLE')
            ->assertDontSee('test-api-key');

        Http::assertSentCount(1);
    }

    public function test_upstream_connection_failure_allows_manual_entry(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Http::fake([self::GOOGLE_URL => Http::failedConnection()]);

        $this->postJson(self::PATH, ['query' => 'Nhà văn hóa'])
            ->assertServiceUnavailable()->assertJsonPath('code', 'PLACES_UNAVAILABLE');
    }
}
