<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Templates\CreateNoteTemplateCategory;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\NoteTemplateCategoryRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** POST /api/v1/note-templates: creates a template category, with catalog.manage (RN-PRO-003). */
final readonly class CreateNoteTemplateCategoryController
{
    public function __construct(
        private CreateNoteTemplateCategory $createCategory,
        private CurrentActor $actor,
    ) {}

    public function __invoke(NoteTemplateCategoryRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->createCategory->handle($this->actor->get(), $request->name(), $request->phrases())], 201);
    }
}
