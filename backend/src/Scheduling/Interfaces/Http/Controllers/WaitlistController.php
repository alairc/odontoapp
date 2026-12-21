<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OdontoApp\Scheduling\Application\Waitlist\ListWaitlist;

/** GET /api/v1/waitlist?patient_id=: the waiting list, or one patient's requests in any status, without permission (RN-AGE-051, 052). */
final readonly class WaitlistController
{
    public function __construct(private ListWaitlist $listWaitlist) {}

    public function __invoke(Request $request): JsonResponse
    {
        $patientId = $request->input('patient_id');

        return new JsonResponse(['data' => $this->listWaitlist->handle(is_string($patientId) ? $patientId : null)]);
    }
}
