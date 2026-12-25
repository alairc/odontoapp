<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** procedure-groups/{group}: an empty group at version 1; the body serves PUT and DELETE (RN-CAT-001, RN-CAT-017). */
final class ProcedureGroupFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $group = CatalogInput::group($clinicId, 'Odontopediatria '.bin2hex(random_bytes(3)));

        return new CrossTenantCall(['group' => $group->value], ['version' => 1, 'name' => 'Odontopediatria infantil '.bin2hex(random_bytes(3))]);
    }
}
