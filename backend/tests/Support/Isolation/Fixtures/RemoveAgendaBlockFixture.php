<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Scheduling\Domain\AgendaBlock;
use OdontoApp\Scheduling\Domain\AgendaBlockRepository;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Tenancy\InTenant;

/** DELETE agenda-blocks/{block}: a one-day block on the agenda of the titular. */
final class RemoveAgendaBlockFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $clock = app(Clock::class);
        $id = Uuid::generate($clock);

        InTenant::run($clinicId, static function () use ($clock, $clinicId, $titular, $id): void {
            app(AgendaBlockRepository::class)->add(AgendaBlock::create($id, $clinicId, $titular, ['from' => '2030-01-07'], CalendarDate::of($clock->today()), $titular, $clock->now()));
        });

        return new CrossTenantCall(['block' => $id->value]);
    }
}
