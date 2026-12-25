<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/**
 * price-tables/{table}/adjustments and its preview: a table with one priced
 * procedure; the body serves both (RN-CAT-018).
 */
final class PriceAdjustmentFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $table = CatalogInput::insuranceTable($clinicId, 'Convênio '.bin2hex(random_bytes(3)));
        $group = CatalogInput::group($clinicId, 'Prevenção '.bin2hex(random_bytes(3)));
        $procedure = CatalogInput::procedure($clinicId, $group, 'Profilaxia '.bin2hex(random_bytes(3)));
        CatalogInput::price($clinicId, $table, $procedure, 10000);

        return new CrossTenantCall(['table' => $table->value], [
            'percent' => '10',
            'items' => [['procedure_id' => $procedure->value, 'before_cents' => 10000, 'after_cents' => 11000]],
        ]);
    }
}
