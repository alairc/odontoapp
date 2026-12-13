<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** PUT users/{user}/kind */
final class ChangeUserKindFixture extends ClinicMemberFixture
{
    protected function payload(): array
    {
        return ['kind' => 'professional', 'agenda_color' => 'red'];
    }
}
