<?php

declare(strict_types=1);

namespace Tests\Support\Authorization\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** POST procedures: a new procedure in a group of the clinic (RN-CAT-002). */
final class CreateProcedureFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $group = CatalogInput::group($clinicId, 'Dentística '.bin2hex(random_bytes(3)));

        return new CrossTenantCall([], ['group_id' => $group->value, 'name' => 'Restauração em resina '.bin2hex(random_bytes(3))]);
    }
}
