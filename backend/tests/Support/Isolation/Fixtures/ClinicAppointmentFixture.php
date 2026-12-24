<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/**
 * A commitment on the agenda of the titular, for the routes
 * appointments/{appointment}; the body is the one each route accepts (a new
 * appointment is at version 1). The probe may ask for several in the same
 * clinic and move them; each gets a Monday of its own, from 2027-01-04 on: Monday is in the default grid and in the one the probe of PUT working-hours saves, since
 * the agenda refuses overlaps (RN-AGE-010).
 */
abstract class ClinicAppointmentFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $taken = InTenant::run($clinicId, static fn (): int => DB::table('scheduling.appointments')->count());
        $date = (new DateTimeImmutable(AppointmentInput::MONDAY))->modify('+'.(7 * $taken).' days')->format('Y-m-d');
        $id = AppointmentInput::storedCommitment($clinicId, $titular, $titular, $date, '09:00', '09:30');

        return new CrossTenantCall(['appointment' => $id->value], $this->payload($date));
    }

    /**
     * @param  string  $date  the day of the appointment
     * @return array<string, mixed>
     */
    abstract protected function payload(string $date): array;
}
