<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Isolation\CrossTenantCall;

/** POST patients/{patient}/treatment-plans: an empty budget in a table of the clinic, for the titular (RN-PLA-020). */
final class CreatePlanFixture extends ClinicPatientFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $call = parent::create($clinicId, $titular);
        $table = CatalogInput::insuranceTable($clinicId, 'Convênio '.bin2hex(random_bytes(3)));

        return new CrossTenantCall($call->parameters, ['responsible_id' => $titular->value, 'price_table_id' => $table->value]);
    }

    protected function payload(): array
    {
        return [];
    }
}
