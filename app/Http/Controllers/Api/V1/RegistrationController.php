<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Registrations\RegistrationMutationRequest;
use App\Http\Resources\V1\RegistrationResource;
use App\Http\Responses\ApiResponse;
use App\Services\EventReadService;
use App\Services\RegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegistrationController extends Controller
{
    public function __construct(
        private readonly RegistrationService $writer,
        private readonly EventReadService $reader,
    ) {}

    public function mine(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['sometimes', 'required', 'integer', 'min:1']]);
        $events = $this->reader->registered($request->user(), (int) ($data['page'] ?? 1));

        return ApiResponse::paginated($events, fn (array $event) => $event);
    }

    public function participants(Request $request, string $schedule): JsonResponse
    {
        $data = $request->validate(['page' => ['sometimes', 'required', 'integer', 'min:1']]);
        $participants = $this->reader->participants($request->user(), $schedule, (int) ($data['page'] ?? 1));

        return ApiResponse::paginated($participants, fn (array $participant) => $participant);
    }

    public function store(RegistrationMutationRequest $request, string $schedule): JsonResponse
    {
        $result = $this->writer->register($request->user(), $schedule);

        return ApiResponse::success(
            RegistrationResource::make($result['registration'])->resolve(),
            $result['created'] ? 201 : 200,
        );
    }

    public function cancel(RegistrationMutationRequest $request, string $schedule): JsonResponse
    {
        $registration = $this->writer->cancel($request->user(), $schedule);

        return ApiResponse::success(RegistrationResource::make($registration)->resolve());
    }
}
