<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\Prices\ApplyPriceAdjustment;
use OdontoApp\Catalog\Interfaces\Http\Requests\AdjustmentRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/price-tables/{table}/adjustments: confirms a price adjustment, all or nothing (RN-CAT-018). */
final readonly class ApplyPriceAdjustmentController
{
    public function __construct(
        private ApplyPriceAdjustment $apply,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AdjustmentRequest $request, string $table): JsonResponse
    {
        return new JsonResponse(['data' => $this->apply->handle($this->actor->get(), new Uuid($table), $request->percent(), $request->items())]);
    }
}
