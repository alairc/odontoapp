<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Templates\ChangeNoteTemplateCategory;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\NoteTemplateCategoryChangeRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/note-templates/{category}: renames a category and replaces its phrases (RN-PRO-003). */
final readonly class ChangeNoteTemplateCategoryController
{
    public function __construct(
        private ChangeNoteTemplateCategory $changeCategory,
        private CurrentActor $actor,
    ) {}

    public function __invoke(NoteTemplateCategoryChangeRequest $request, string $category): JsonResponse
    {
        return new JsonResponse(['data' => $this->changeCategory->handle($this->actor->get(), new Uuid($category), $request->version(), $request->name(), $request->phrases())]);
    }
}
