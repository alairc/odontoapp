<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Anamnesis\IssueAnamnesisLink;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\AnamnesisLinkRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/patients/{patient}/anamnesis-links: a new link for the patient to fill the anamnesis (RN-PRO-016, 018). */
final readonly class IssueAnamnesisLinkController
{
    public function __construct(
        private IssueAnamnesisLink $issueLink,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AnamnesisLinkRequest $request, string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->issueLink->handle($this->actor->get(), new Uuid($patient), $request->boolean('send_email'))], 201, ['Cache-Control' => 'no-store']);
    }
}
