<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** DELETE users/{user} and POST users/{user}/reactivation */
final class RemoveUserFixture extends ClinicMemberFixture
{
    protected function payload(): array
    {
        return [];
    }
}
