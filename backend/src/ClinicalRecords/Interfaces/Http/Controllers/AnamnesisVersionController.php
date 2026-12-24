<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Anamnesis\ShowAnamnesisVersion;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/anamnesis/{anamnesis}: one version with its answers, with clinical.view (RN-PRO-012). */
final readonly class AnamnesisVersionController
{
    public function __construct(
        private ShowAnamnesisVersion $showVersion,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $anamnesis): JsonResponse
    {
        return new JsonResponse(['data' => $this->showVersion->handle($this->actor->get(), new Uuid($anamnesis))]);
    }
}
