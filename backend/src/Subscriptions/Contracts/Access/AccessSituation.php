<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Access;

use DateTimeImmutable;

/** What the other modules need to know of the situation of an account. */
final readonly class AccessSituation
{
    /**
     * @param  bool  $delinquent  blocked for an overdue invoice: only the delinquency screen works (RN-ASS-062)
     * @param  bool  $suspended  blocked by an operator: nobody logs in and the public links stop (RN-ASS-064)
     * @param  DateTimeImmutable|null  $lastSuspendedAt  sessions older than it are over, even after the account is reactivated
     */
    public function __construct(
        public bool $delinquent,
        public bool $suspended,
        public ?DateTimeImmutable $lastSuspendedAt,
    ) {}
}
