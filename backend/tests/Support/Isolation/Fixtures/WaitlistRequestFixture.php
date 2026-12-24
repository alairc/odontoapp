<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Scheduling\WaitlistInput;

/**
 * waitlist/{waitlistRequest}: Mariana Lopes on the waiting list of the
 * clinic, for any professional; the body is the one each route accepts (a new
 * request is at version 1).
 */
abstract class WaitlistRequestFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $id = WaitlistInput::stored($clinicId, AppointmentInput::patient($clinicId), $titular);

        return new CrossTenantCall(['waitlistRequest' => $id->value], $this->payload());
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function payload(): array;
}
