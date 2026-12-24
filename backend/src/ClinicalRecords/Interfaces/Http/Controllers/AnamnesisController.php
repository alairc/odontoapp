<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Anamnesis\ShowAnamnesis;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/patients/{patient}/anamnesis: the current anamnesis and every version, with clinical.view (RN-PRO-012, 013). */
final readonly class AnamnesisController
{
    public function __construct(
        private ShowAnamnesis $showAnamnesis,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->showAnamnesis->handle($this->actor->get(), new Uuid($patient))]);
    }
}
