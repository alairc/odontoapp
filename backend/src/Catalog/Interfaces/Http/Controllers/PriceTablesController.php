<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\PriceTables\ListPriceTables;

/** GET /api/v1/price-tables: the price tables of the clinic (RN-CAT-013). */
final readonly class PriceTablesController
{
    public function __construct(private ListPriceTables $listTables) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->listTables->handle()]);
    }
}
