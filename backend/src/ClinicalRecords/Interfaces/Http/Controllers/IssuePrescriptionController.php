<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Prescriptions\IssuePrescription;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\VersionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/prescriptions/{prescription}/issue: issues a prescription draft, by its Professional with a CRO/UF (RN-PRO-046). */
final readonly class IssuePrescriptionController
{
    public function __construct(
        private IssuePrescription $issuePrescription,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $input, string $prescription): JsonResponse
    {
        return new JsonResponse(['data' => $this->issuePrescription->handle($this->actor->get(), new Uuid($prescription), $input->version())]);
    }
}
