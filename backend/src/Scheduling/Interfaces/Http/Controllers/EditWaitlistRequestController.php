<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Waitlist\EditWaitlistRequest;
use OdontoApp\Scheduling\Interfaces\Http\Requests\EditWaitlistRequestRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/waitlist/{request}: changes a request on the list, with schedule.manage (RN-AGE-050). */
final readonly class EditWaitlistRequestController
{
    public function __construct(
        private EditWaitlistRequest $editRequest,
        private CurrentActor $actor,
    ) {}

    public function __invoke(EditWaitlistRequestRequest $request, string $waitlistRequest): JsonResponse
    {
        return new JsonResponse(['data' => $this->editRequest->handle($request->command($this->actor->get()), new Uuid($waitlistRequest), $request->version())]);
    }
}
