<?php

namespace Tests\Feature;

use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class FoundationHttpTest extends TestCase
{
    public function test_success_envelope_wraps_null_data(): void
    {
        Route::get('/api/v1/_foundation/success', fn () => ApiResponse::success(null));

        $this->getJson('/api/v1/_foundation/success')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_validation_returns_localized_messages_with_dotted_field_keys(): void
    {
        Route::post('/api/v1/_foundation/validation', function (Request $request) {
            $request->validate(['schedules.*.capacity' => ['required', 'integer']]);

            return ApiResponse::success(null);
        });

        $this->postJson('/api/v1/_foundation/validation', ['schedules' => [['capacity' => 'abc']]])
            ->assertUnprocessable()
            ->assertExactJson([
                'code' => 'VALIDATION_FAILED',
                'message' => 'Dữ liệu gửi lên không hợp lệ.',
                'errors' => ['schedules.0.capacity' => ['sức chứa của buổi phải là số nguyên.']],
            ]);
    }

    public function test_authentication_and_routing_failures_use_the_api_envelope(): void
    {
        Route::get('/api/v1/_foundation/private', fn () => ApiResponse::success(null))->middleware('auth:sanctum');
        Route::get('/api/v1/_foundation/forbidden', fn () => abort(403));
        Route::post('/api/v1/_foundation/size', fn () => abort(413));

        $this->get('/api/v1/_foundation/private')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->getJson('/api/v1/_foundation/forbidden')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->get('/api/v1/_foundation/missing')->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
        $this->getJson('/api/v1/_foundation/size')->assertStatus(405)->assertHeader('Allow', 'POST');
        $this->postJson('/api/v1/_foundation/size')->assertStatus(413)->assertJsonPath('code', 'PAYLOAD_TOO_LARGE');
    }

    public function test_rate_limit_keeps_retry_after_header(): void
    {
        Route::get('/api/v1/_foundation/throttle', fn () => ApiResponse::success(null))->middleware('throttle:1,1');

        $this->getJson('/api/v1/_foundation/throttle')->assertOk();
        $this->getJson('/api/v1/_foundation/throttle')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
    }

    public function test_internal_errors_do_not_expose_exception_details(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/v1/_foundation/error', fn () => throw new RuntimeException('Lỗi nội bộ mẫu.'));

        $this->getJson('/api/v1/_foundation/error')
            ->assertInternalServerError()
            ->assertExactJson([
                'code' => 'INTERNAL_ERROR',
                'message' => 'Đã xảy ra lỗi. Vui lòng thử lại sau.',
            ]);
    }

    public function test_pagination_keeps_filters_and_empty_page_metadata(): void
    {
        Route::get('/api/v1/_foundation/list', function (Request $request) {
            $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
            $items = $request->query('q') === 'rỗng' ? [] : range(1, 21);
            $page = $request->integer('page', 1);
            $size = ApiResponse::PER_PAGE;
            $paginator = new LengthAwarePaginator(
                array_slice($items, ($page - 1) * $size, $size),
                count($items),
                $size,
                $page,
                ['path' => $request->url()],
            );

            return ApiResponse::paginated($paginator, fn (int $id) => ['id' => $id], $request->query());
        });

        $page = $this->getJson('/api/v1/_foundation/list?q=demo')->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.id', 1)
            ->assertJsonPath('meta', ['current_page' => 1, 'per_page' => 20, 'last_page' => 2, 'total' => 21])
            ->assertJsonPath('links.prev', null);
        parse_str(parse_url($page->json('links.next'), PHP_URL_QUERY), $query);
        $this->assertSame(['q' => 'demo', 'page' => '2'], $query);

        $this->getJson('/api/v1/_foundation/list?page=2')->assertOk()
            ->assertJsonPath('data', [['id' => 21]])
            ->assertJsonPath('links.next', null);
        $this->getJson('/api/v1/_foundation/list?page=3')->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta', ['current_page' => 3, 'per_page' => 20, 'last_page' => 2, 'total' => 21])
            ->assertJsonPath('links.prev', null)
            ->assertJsonPath('links.next', null);
        $this->getJson('/api/v1/_foundation/list?q='.urlencode('rỗng'))->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta', ['current_page' => 1, 'per_page' => 20, 'last_page' => 1, 'total' => 0]);
        $this->getJson('/api/v1/_foundation/list?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
    }
}
