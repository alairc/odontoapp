<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** PUT users/{user}/permissions */
final class ChangeUserPermissionsFixture extends ClinicMemberFixture
{
    protected function payload(): array
    {
        return ['permissions' => ['users.view']];
    }
}
