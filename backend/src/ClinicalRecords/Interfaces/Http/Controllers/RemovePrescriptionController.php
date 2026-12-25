<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\ClinicalRecords\Application\Prescriptions\RemovePrescription;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\VersionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/prescriptions/{prescription}: removes a prescription draft (RN-PRO-046). */
final readonly class RemovePrescriptionController
{
    public function __construct(
        private RemovePrescription $removePrescription,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $input, string $prescription): Response
    {
        $this->removePrescription->handle($this->actor->get(), new Uuid($prescription), $input->version());

        return new Response(status: 204);
    }
}
