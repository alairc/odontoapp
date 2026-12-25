<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\Prices\SetProcedurePrice;
use OdontoApp\Catalog\Interfaces\Http\Requests\PriceRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/price-tables/{table}/prices/{procedure}: sets or takes away a price (RN-CAT-003, RN-CAT-015). */
final readonly class SetProcedurePriceController
{
    public function __construct(
        private SetProcedurePrice $setPrice,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PriceRequest $request, string $table, string $procedure): JsonResponse
    {
        return new JsonResponse(['data' => $this->setPrice->handle($this->actor->get(), new Uuid($table), new Uuid($procedure), $request->cents())]);
    }
}
