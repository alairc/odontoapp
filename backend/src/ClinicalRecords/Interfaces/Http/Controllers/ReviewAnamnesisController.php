<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Anamnesis\ReviewAnamnesis;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/anamnesis/{anamnesis}/review: a Professional reviews a version the patient filled (RN-PRO-014). */
final readonly class ReviewAnamnesisController
{
    public function __construct(
        private ReviewAnamnesis $reviewAnamnesis,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $anamnesis): JsonResponse
    {
        return new JsonResponse(['data' => $this->reviewAnamnesis->handle($this->actor->get(), new Uuid($anamnesis))]);
    }
}
