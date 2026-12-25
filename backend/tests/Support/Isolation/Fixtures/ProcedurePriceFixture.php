<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** PUT price-tables/{table}/prices/{procedure}: sets a price of a procedure in a table of the clinic (RN-CAT-003). */
final class ProcedurePriceFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $table = CatalogInput::insuranceTable($clinicId, 'Convênio '.bin2hex(random_bytes(3)));
        $group = CatalogInput::group($clinicId, 'Prótese '.bin2hex(random_bytes(3)));
        $procedure = CatalogInput::procedure($clinicId, $group, 'Coroa metalocerâmica '.bin2hex(random_bytes(3)));

        return new CrossTenantCall(['table' => $table->value, 'procedure' => $procedure->value], ['price_cents' => 120000]);
    }
}
