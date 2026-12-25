<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Prescriptions\AnnulPrescription;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\AnnulExamRequestRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/prescriptions/{prescription}/annul: annuls an issued prescription, with a reason (RN-PRO-046). */
final readonly class AnnulPrescriptionController
{
    public function __construct(
        private AnnulPrescription $annulPrescription,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AnnulExamRequestRequest $input, string $prescription): JsonResponse
    {
        return new JsonResponse(['data' => $this->annulPrescription->handle($this->actor->get(), new Uuid($prescription), $input->version(), $input->reason())]);
    }
}
