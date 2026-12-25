<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\Catalog\Application\PriceTables\RemovePriceTable;
use OdontoApp\Catalog\Interfaces\Http\Requests\VersionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/price-tables/{table}: removes a health insurance price table (RN-CAT-013, RN-CAT-014). */
final readonly class RemovePriceTableController
{
    public function __construct(
        private RemovePriceTable $removeTable,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $request, string $table): Response
    {
        $this->removeTable->handle($this->actor->get(), new Uuid($table), $request->version());

        return new Response(status: 204);
    }
}
