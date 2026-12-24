<?php

declare(strict_types=1);

namespace Tests\Support\Scheduling;

use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\WaitlistRequest;
use OdontoApp\Scheduling\Domain\WaitlistRequestRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/** Waiting-list requests stored straight through the repository, for fixtures. */
final class WaitlistInput
{
    /**
     * @param  array{weekdays?: list<int>, shift?: string, until?: string|null, note?: string|null}  $preferences
     */
    public static function stored(Uuid $clinicId, Uuid $patientId, Uuid $by, ?Uuid $professionalId = null, array $preferences = []): Uuid
    {
        $clock = app(Clock::class);
        $id = Uuid::generate($clock);

        InTenant::run($clinicId, static function () use ($clock, $clinicId, $patientId, $by, $professionalId, $preferences, $id): void {
            app(WaitlistRequestRepository::class)->save(
                WaitlistRequest::add($id, $clinicId, $patientId, $professionalId, $preferences, CalendarDate::of($clock->today()), $by, $clock->now()),
            );
        });

        return $id;
    }
}
