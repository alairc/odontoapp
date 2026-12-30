<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ShowPlanUsage;

use OdontoApp\ClinicalRecords\Contracts\ExamStorage;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicSeats;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Subscriptions\Contracts\Limits\ClinicLimits;
use OdontoApp\Subscriptions\Domain\ValueObject\LimitUse;

/**
 * The use of each limit of the plan (RN-ASS-012), for the subscription screen
 * of the titular. Each module counts its own use, with the same count it
 * refuses by, pending invitations included.
 *
 * @phpstan-type SeatUseData array{used: int, limit: int|null, near_limit: bool}
 * @phpstan-type PlanUsageData array{professionals: SeatUseData, users: SeatUseData, exam_storage: array{used_bytes: int, limit_bytes: int|null, near_limit: bool}}
 */
#[NoPermissionRequired(reason: 'A prerogative of the titular, not a key of the catalog (RN-ASS-012, RN-ASS-072); checked here.')]
final readonly class ShowPlanUsage
{
    public function __construct(
        private ClinicLimits $limits,
        private ClinicSeats $seats,
        private ExamStorage $examStorage,
    ) {}

    /**
     * @return PlanUsageData
     *
     * @throws DomainException SUBSCRIPTION_TITULAR_ONLY
     */
    public function handle(Actor $actor): array
    {
        if (! $actor->titular) {
            throw DomainException::notAllowed('SUBSCRIPTION_TITULAR_ONLY', 'Só o titular da conta vê a assinatura.');
        }

        $limits = $this->limits->current();
        $seats = $this->seats->inUse();
        $storage = new LimitUse($this->examStorage->usedBytes(), $this->examStorage->limitBytes());

        return [
            'professionals' => self::seatUse(new LimitUse($seats->professionals, $limits?->maxProfessionals)),
            'users' => self::seatUse(new LimitUse($seats->users, $limits?->maxUsers)),
            'exam_storage' => ['used_bytes' => $storage->used, 'limit_bytes' => $storage->limit, 'near_limit' => $storage->nearLimit()],
        ];
    }

    /**
     * @return SeatUseData
     */
    private static function seatUse(LimitUse $use): array
    {
        return ['used' => $use->used, 'limit' => $use->limit, 'near_limit' => $use->nearLimit()];
    }
}
