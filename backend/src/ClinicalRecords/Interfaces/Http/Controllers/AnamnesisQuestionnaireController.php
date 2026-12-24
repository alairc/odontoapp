<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OdontoApp\ClinicalRecords\Application\Anamnesis\ShowAnamnesisQuestionnaire;

/** GET /api/v1/anamnesis-questionnaire?version=: the questions of a version of the questionnaire, the current one by default (RN-PRO-010). */
final readonly class AnamnesisQuestionnaireController
{
    public function __construct(private ShowAnamnesisQuestionnaire $showQuestionnaire) {}

    public function __invoke(Request $request): JsonResponse
    {
        $version = $request->query('version');

        return new JsonResponse(['data' => $this->showQuestionnaire->handle(match (true) {
            $version === null => null,
            is_string($version) && ctype_digit($version) && strlen($version) < 6 => (int) $version,
            default => 0,
        })]);
    }
}
