<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\ClinicalRecords\Application\Templates\RemoveNoteTemplateCategory;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\VersionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/note-templates/{category}: removes a category with its phrases (RN-PRO-003). */
final readonly class RemoveNoteTemplateCategoryController
{
    public function __construct(
        private RemoveNoteTemplateCategory $removeCategory,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $request, string $category): Response
    {
        $this->removeCategory->handle($this->actor->get(), new Uuid($category), $request->version());

        return new Response(status: 204);
    }
}
