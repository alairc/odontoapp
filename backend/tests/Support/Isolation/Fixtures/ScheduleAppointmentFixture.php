<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;

/**
 * POST agendas/{professional}/appointments: a commitment on the agenda of the
 * titular, who is a Professional (Dra. Maria Teles), inside the default grid.
 */
final class ScheduleAppointmentFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['professional' => $titular->value], AppointmentInput::commitment());
    }
}
