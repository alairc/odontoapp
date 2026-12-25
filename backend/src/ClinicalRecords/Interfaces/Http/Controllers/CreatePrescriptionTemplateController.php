<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Prescriptions\CreatePrescriptionTemplate;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\PrescriptionTemplateRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** POST /api/v1/prescription-templates: creates a prescription template, with catalog.manage (RN-PRO-040). */
final readonly class CreatePrescriptionTemplateController
{
    public function __construct(
        private CreatePrescriptionTemplate $createTemplate,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PrescriptionTemplateRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->createTemplate->handle($this->actor->get(), $request->template())], 201, [], JSON_UNESCAPED_UNICODE);
    }
}
