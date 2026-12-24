<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** GET users/{user}/permissions */
final class UserPermissionsFixture extends ClinicMemberFixture
{
    protected function payload(): array
    {
        return [];
    }
}
