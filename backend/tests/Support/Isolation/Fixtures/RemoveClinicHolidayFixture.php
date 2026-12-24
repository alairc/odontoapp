<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Scheduling\Domain\ClinicHoliday;
use OdontoApp\Scheduling\Domain\ClinicHolidayRepository;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Tenancy\InTenant;

/** DELETE clinic-holidays/{holiday}: a one-day holiday of the clinic, far ahead. */
final class RemoveClinicHolidayFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $clock = app(Clock::class);
        $id = Uuid::generate($clock);

        InTenant::run($clinicId, static function () use ($clock, $clinicId, $titular, $id): void {
            app(ClinicHolidayRepository::class)->add(ClinicHoliday::create($id, $clinicId, ['from' => '2030-01-07', 'name' => 'Recesso'], CalendarDate::of($clock->today()), $titular, $clock->now()));
        });

        return new CrossTenantCall(['holiday' => $id->value]);
    }
}
