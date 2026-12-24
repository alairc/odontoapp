<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;

/** GET agendas/{professional}/waitlist-matches: an afternoon hour of a Monday on the titular's agenda. */
final class WaitlistMatchesFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['professional' => $titular->value], ['date' => AppointmentInput::MONDAY, 'start' => '14:00', 'end' => '15:00']);
    }
}
