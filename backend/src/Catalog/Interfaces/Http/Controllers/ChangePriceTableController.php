<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\PriceTables\ChangePriceTable;
use OdontoApp\Catalog\Interfaces\Http\Requests\PriceTableChangeRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/price-tables/{table}: renames, inactivates or reactivates a price table (RN-CAT-013). */
final readonly class ChangePriceTableController
{
    public function __construct(
        private ChangePriceTable $changeTable,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PriceTableChangeRequest $request, string $table): JsonResponse
    {
        return new JsonResponse(['data' => $this->changeTable->handle($this->actor->get(), new Uuid($table), $request->version(), $request->name(), $request->active())]);
    }
}
