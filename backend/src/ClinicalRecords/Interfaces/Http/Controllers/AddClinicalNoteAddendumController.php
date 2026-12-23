<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Notes\AddClinicalNoteAddendum;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\ClinicalNoteRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/clinical-notes/{note}/addenda: adds an addendum under an evolution, with clinical.write (RN-PRO-007). */
final readonly class AddClinicalNoteAddendumController
{
    public function __construct(
        private AddClinicalNoteAddendum $addAddendum,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ClinicalNoteRequest $request, string $note): JsonResponse
    {
        return new JsonResponse(['data' => $this->addAddendum->handle($this->actor->get(), new Uuid($note), $request->text('text'))], 201);
    }
}
