<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Waitlist\CloseWaitlistRequest;
use OdontoApp\Scheduling\Interfaces\Http\Requests\CloseWaitlistRequestRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/waitlist/{request}/close: takes a request off the list by hand, with schedule.manage (RN-AGE-052). */
final readonly class CloseWaitlistRequestController
{
    public function __construct(
        private CloseWaitlistRequest $closeRequest,
        private CurrentActor $actor,
    ) {}

    public function __invoke(CloseWaitlistRequestRequest $request, string $waitlistRequest): JsonResponse
    {
        return new JsonResponse(['data' => $this->closeRequest->handle($this->actor->get(), new Uuid($waitlistRequest), $request->version())]);
    }
}
