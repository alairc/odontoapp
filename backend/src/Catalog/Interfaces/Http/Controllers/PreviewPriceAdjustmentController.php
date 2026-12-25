<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\Prices\PreviewPriceAdjustment;
use OdontoApp\Catalog\Interfaces\Http\Requests\AdjustmentPreviewRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/price-tables/{table}/adjustments/preview: the preview of a price adjustment, saving nothing (RN-CAT-018). */
final readonly class PreviewPriceAdjustmentController
{
    public function __construct(
        private PreviewPriceAdjustment $preview,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AdjustmentPreviewRequest $request, string $table): JsonResponse
    {
        return new JsonResponse(['data' => $this->preview->handle(
            $this->actor->get(),
            new Uuid($table),
            $request->percent(),
            $request->groupId(),
            $request->procedureIds(),
            $request->withInactive(),
        )]);
    }
}
