<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** procedures/{procedure}: a procedure at version 1; the body serves PUT and DELETE (RN-CAT-002, RN-CAT-016). */
final class ProcedureFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $group = CatalogInput::group($clinicId, 'Endodontia '.bin2hex(random_bytes(3)));
        $name = 'Tratamento endodôntico '.bin2hex(random_bytes(3));
        $procedure = CatalogInput::procedure($clinicId, $group, $name);

        return new CrossTenantCall(['procedure' => $procedure->value], ['version' => 1, 'group_id' => $group->value, 'name' => $name, 'active' => false]);
    }
}
