<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** A request of a clinic to change plans, as the backoffice sees it (RN-ASS-070, RN-BKO-019). */
final readonly class PlanChangeRecord
{
    public const string OPEN = 'open';

    /**
     * @param  string  $status  open, confirmed, rejected or replaced
     * @param  int  $examStorageBytes  in use on the day of the request
     */
    public function __construct(
        public Uuid $requestId,
        public Uuid $clinicId,
        public string $status,
        public PlanChangeSide $from,
        public PlanChangeSide $to,
        public bool $planActive,
        public int $examStorageBytes,
        public DateTimeImmutable $requestedAt,
        public ?DateTimeImmutable $decidedAt,
        public ?string $rejectionReason,
    ) {}
}
