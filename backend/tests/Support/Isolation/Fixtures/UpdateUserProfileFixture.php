<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** PUT users/{user}/profile */
final class UpdateUserProfileFixture extends ClinicMemberFixture
{
    protected function payload(): array
    {
        return ['name' => 'Joana Lima Souza'];
    }
}
