<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\PriceTables\CreatePriceTable;
use OdontoApp\Catalog\Interfaces\Http\Requests\NameRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** POST /api/v1/price-tables: creates a health insurance price table (RN-CAT-013). */
final readonly class CreatePriceTableController
{
    public function __construct(
        private CreatePriceTable $createTable,
        private CurrentActor $actor,
    ) {}

    public function __invoke(NameRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->createTable->handle($this->actor->get(), $request->name())], 201);
    }
}
