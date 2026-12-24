<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Waitlist\AddWaitlistRequest;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AddWaitlistRequestRequest;

/** POST /api/v1/waitlist: puts a patient on the waiting list (201), with schedule.manage (RN-AGE-050). */
final readonly class AddWaitlistRequestController
{
    public function __construct(
        private AddWaitlistRequest $addRequest,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AddWaitlistRequestRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->addRequest->handle($request->command($this->actor->get()))], 201);
    }
}
