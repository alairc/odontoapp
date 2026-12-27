<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Notes\ListClinicalNotes;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/patients/{patient}/clinical-notes: the evolutions of a patient, with clinical.view (PRD-004 §1). */
final readonly class ClinicalNotesController
{
    public function __construct(
        private ListClinicalNotes $listNotes,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->listNotes->handle($this->actor->get(), new Uuid($patient))]);
    }
}
