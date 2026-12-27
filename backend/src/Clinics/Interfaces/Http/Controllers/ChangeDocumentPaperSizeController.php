<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Clinics\Application\Documents\ChangeDocumentPaperSize;
use OdontoApp\Clinics\Interfaces\Http\Requests\ChangeDocumentPaperSizeRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** PUT /api/v1/clinic/document-settings: the titular chooses A5 or A4 for the documents (RN-PRO-045, D-085). */
final readonly class ChangeDocumentPaperSizeController
{
    public function __construct(
        private ChangeDocumentPaperSize $changeDocumentPaperSize,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ChangeDocumentPaperSizeRequest $request): JsonResponse
    {
        $paperSize = $this->changeDocumentPaperSize->handle($this->actor->get(), $request->string('paper_size')->toString());

        return new JsonResponse(['data' => ['paper_size' => $paperSize->value]]);
    }
}
