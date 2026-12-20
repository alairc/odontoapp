<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/**
 * GET appointments/{appointment}: a commitment on the agenda of the titular.
 * The probe may ask for several in the same clinic; each takes the next free
 * half hour from 08:00, since the agenda refuses overlaps (RN-AGE-010).
 */
final class AppointmentFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $taken = InTenant::run($clinicId, static fn (): int => DB::table('scheduling.appointments')->count());
        $start = 8 * 60 + 30 * $taken;
        $time = static fn (int $minutes): string => sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);

        return new CrossTenantCall(
            ['appointment' => AppointmentInput::storedCommitment($clinicId, $titular, $titular, AppointmentInput::MONDAY, $time($start), $time($start + 30))->value],
            [],
        );
    }
}
