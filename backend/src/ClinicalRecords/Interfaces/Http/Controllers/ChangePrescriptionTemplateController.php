<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Prescriptions\ChangePrescriptionTemplate;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\PrescriptionTemplateChangeRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/prescription-templates/{template}: replaces the fields of a template (RN-PRO-040). */
final readonly class ChangePrescriptionTemplateController
{
    public function __construct(
        private ChangePrescriptionTemplate $changeTemplate,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PrescriptionTemplateChangeRequest $request, string $template): JsonResponse
    {
        return new JsonResponse(['data' => $this->changeTemplate->handle($this->actor->get(), new Uuid($template), $request->version(), $request->template())], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
