<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** price-tables/{table}: a health insurance table at version 1; the body serves PUT and DELETE (RN-CAT-013). */
final class PriceTableFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $table = CatalogInput::insuranceTable($clinicId, 'Convênio '.bin2hex(random_bytes(3)));

        return new CrossTenantCall(['table' => $table->value], ['version' => 1, 'name' => 'Convênio novo '.bin2hex(random_bytes(3)), 'active' => false]);
    }
}
