<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;

/**
 * POST agendas/{professional}/appointment-series and its preview: a commitment
 * on the titular's agenda, Monday 2027-06-07 to Tuesday, 15:00–15:30. Far from
 * the Mondays the other fixtures take (ClinicAppointmentFixture); the Tuesday
 * is skipped in the grid of Monday and Saturday the probe of PUT working-hours
 * saves (D-063).
 */
final class AppointmentSeriesFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['professional' => $titular->value], [
            ...AppointmentInput::commitment(['date' => '2027-06-07', 'start' => '15:00', 'end' => '15:30']),
            'repeat' => ['until' => '2027-06-08'],
        ]);
    }
}
