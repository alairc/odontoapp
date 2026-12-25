<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\ClinicalRecords\Application\Prescriptions\RemovePrescriptionTemplate;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\VersionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/prescription-templates/{template}: removes a template for good (RN-PRO-040, D-085). */
final readonly class RemovePrescriptionTemplateController
{
    public function __construct(
        private RemovePrescriptionTemplate $removeTemplate,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $request, string $template): Response
    {
        $this->removeTemplate->handle($this->actor->get(), new Uuid($template), $request->version());

        return new Response(status: 204);
    }
}
