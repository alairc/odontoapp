<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Plan;

use OdontoApp\IdentityAccess\Application\Port\SeatCounter;
use OdontoApp\IdentityAccess\Domain\PlanSeats;
use OdontoApp\IdentityAccess\Domain\UserKind;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Subscriptions\Contracts\Limits\ClinicLimits;

/**
 * Asks the plan for its limits and checks the seats of the clinic, inside the
 * transaction that adds the person (RN-ASS-007, RN-ASS-008, ADR-0013 §4). An
 * account without a plan has no limit of users (D-094).
 */
final readonly class SeatGuard
{
    public function __construct(
        private ClinicLimits $limits,
        private SeatCounter $seats,
    ) {}

    /**
     * @throws DomainException PLAN_LIMIT_REACHED
     */
    public function assertRoomForMember(UserKind $kind): void
    {
        $this->seats()?->assertRoomForMember($kind);
    }

    /**
     * @throws DomainException PLAN_LIMIT_REACHED
     */
    public function assertRoomForProfessional(): void
    {
        $this->seats()?->assertRoomForProfessional();
    }

    private function seats(): ?PlanSeats
    {
        $limits = $this->limits->current();

        if ($limits === null) {
            return null;
        }

        $inUse = $this->seats->countForUpdate();

        return new PlanSeats($limits->maxProfessionals, $limits->maxUsers, $inUse->professionals, $inUse->users);
    }
}
