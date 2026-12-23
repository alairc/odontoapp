<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Templates\ListNoteTemplates;

/** GET /api/v1/note-templates: the evolution template categories of the clinic (RN-PRO-003). */
final readonly class NoteTemplatesController
{
    public function __construct(private ListNoteTemplates $listTemplates) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->listTemplates->handle()]);
    }
}
