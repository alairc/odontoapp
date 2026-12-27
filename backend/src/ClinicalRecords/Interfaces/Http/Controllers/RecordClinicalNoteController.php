<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Notes\RecordClinicalNote;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\ClinicalNoteRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/patients/{patient}/clinical-notes: records an evolution, with clinical.write, by a Professional (RN-PRO-001, D-073), linked or not to an appointment of the day (RN-PRO-006). */
final readonly class RecordClinicalNoteController
{
    public function __construct(
        private RecordClinicalNote $recordNote,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ClinicalNoteRequest $request, string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->recordNote->handle($this->actor->get(), new Uuid($patient), $request->text('date'), $request->text('text'), $request->text('appointment_id'))], 201);
    }
}
