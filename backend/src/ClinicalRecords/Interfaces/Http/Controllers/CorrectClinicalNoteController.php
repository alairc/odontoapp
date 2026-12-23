<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Notes\CorrectClinicalNote;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\ClinicalNoteChangeRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/clinical-notes/{note}: corrects an evolution or addendum, by its author within 24 hours (RN-PRO-004). */
final readonly class CorrectClinicalNoteController
{
    public function __construct(
        private CorrectClinicalNote $correctNote,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ClinicalNoteChangeRequest $request, string $note): JsonResponse
    {
        return new JsonResponse(['data' => $this->correctNote->handle($this->actor->get(), new Uuid($note), $request->version(), $request->text('date'), $request->text('text'), $request->text('reason'))]);
    }
}
