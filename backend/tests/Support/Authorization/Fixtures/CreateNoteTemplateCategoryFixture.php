<?php

declare(strict_types=1);

namespace Tests\Support\Authorization\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** POST note-templates: a new category with one phrase (RN-PRO-003). */
final class CreateNoteTemplateCategoryFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall([], ['name' => 'Prótese '.bin2hex(random_bytes(3)), 'phrases' => ['Moldagem com alginato.']]);
    }
}
