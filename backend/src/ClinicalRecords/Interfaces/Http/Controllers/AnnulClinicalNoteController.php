<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Notes\AnnulClinicalNote;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\ClinicalNoteChangeRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/clinical-notes/{note}/annul: annuls an evolution or addendum with a reason, by its author or the titular (RN-PRO-005). */
final readonly class AnnulClinicalNoteController
{
    public function __construct(
        private AnnulClinicalNote $annulNote,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ClinicalNoteChangeRequest $request, string $note): JsonResponse
    {
        return new JsonResponse(['data' => $this->annulNote->handle($this->actor->get(), new Uuid($note), $request->version(), $request->text('reason'))]);
    }
}
