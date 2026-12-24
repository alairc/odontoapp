<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** POST waitlist/{waitlistRequest}/close: taken off the list by hand. */
final class CloseWaitlistRequestFixture extends WaitlistRequestFixture
{
    protected function payload(): array
    {
        return ['version' => 1];
    }
}
