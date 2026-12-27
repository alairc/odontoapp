<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Anamnesis\RecordAnamnesis;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\AnamnesisRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/patients/{patient}/anamnesis: a new version filled at the clinic, with clinical.write (RN-PRO-012, 015). */
final readonly class RecordAnamnesisController
{
    public function __construct(
        private RecordAnamnesis $recordAnamnesis,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AnamnesisRequest $request, string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->recordAnamnesis->handle($this->actor->get(), new Uuid($patient), $request->answers(), $request->declared())], 201);
    }
}
