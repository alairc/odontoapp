<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Anamnesis\SubmitAnamnesisLink;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\AnamnesisLinkTokenRequest;

/** POST /api/v1/anamnesis-link/submit: the patient sends the anamnesis by the link, without login (RN-PRO-017). */
final readonly class SubmitAnamnesisLinkController
{
    public function __construct(private SubmitAnamnesisLink $submitLink) {}

    public function __invoke(AnamnesisLinkTokenRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->submitLink->handle($request->token(), $request->answers(), $request->declared())], 201, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE);
    }
}
