<?php

declare(strict_types=1);

namespace Tests\Support\Authorization\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** POST clinic-holidays: a one-day holiday far ahead that closes the agenda (RN-AGE-040). */
final class CreateClinicHolidayFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall([], ['from' => '2030-01-07', 'name' => 'Recesso', 'blocks_agenda' => true]);
    }
}
