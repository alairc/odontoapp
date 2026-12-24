<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Anamnesis\InspectAnamnesisLink;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\AnamnesisLinkTokenRequest;

/** POST /api/v1/anamnesis-link/inspect: what the patient's page of the link shows, without login (RN-PRO-016). */
final readonly class InspectAnamnesisLinkController
{
    public function __construct(private InspectAnamnesisLink $inspectLink) {}

    public function __invoke(AnamnesisLinkTokenRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->inspectLink->handle($request->token())], 200, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE);
    }
}
