<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\GridInput;

/**
 * GET and PUT agendas/{professional}/working-hours: the agenda of the titular,
 * who is a Professional (Dra. Maria Teles). The body is a valid grid from today
 * on; GET ignores it.
 */
final class AgendaWorkingHoursFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['professional' => $titular->value], GridInput::of());
    }
}
