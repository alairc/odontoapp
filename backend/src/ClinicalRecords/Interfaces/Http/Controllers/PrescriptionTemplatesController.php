<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Prescriptions\ListPrescriptionTemplates;

/** GET /api/v1/prescription-templates: the prescription templates of the clinic, by name (RN-PRO-040). */
final readonly class PrescriptionTemplatesController
{
    public function __construct(private ListPrescriptionTemplates $listTemplates) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->listTemplates->handle()], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
