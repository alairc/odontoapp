<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** PUT waitlist/{waitlistRequest}: the afternoon only. */
final class EditWaitlistRequestFixture extends WaitlistRequestFixture
{
    protected function payload(): array
    {
        return ['version' => 1, 'shift' => 'afternoon'];
    }
}
