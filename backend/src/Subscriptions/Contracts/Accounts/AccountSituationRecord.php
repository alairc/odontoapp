<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use DateTimeImmutable;

/** The situation of an account as the backoffice sees it (PRD-009 §8). The days are midnight UTC. */
final readonly class AccountSituationRecord
{
    public const string TRIAL = 'trial';

    public const string ACTIVE = 'active';

    public const string DELINQUENT = 'delinquent';

    public const string SUSPENDED = 'suspended';

    /**
     * @param  string  $state  one of the constants, from the dates and the suspension
     * @param  DateTimeImmutable|null  $graceEndsOn  an invoice is overdue and blocks the account after this day (RN-ASS-060)
     * @param  DateTimeImmutable|null  $delinquentSince  the first day of the block, also while suspended (RN-ASS-061)
     * @param  int  $daysDelinquent  that first day counts as 1; 0 when not delinquent (RN-ASS-066)
     * @param  DateTimeImmutable|null  $suspendedAt  null when not suspended
     */
    public function __construct(
        public string $state,
        public ?DateTimeImmutable $graceEndsOn,
        public ?DateTimeImmutable $delinquentSince,
        public int $daysDelinquent,
        public ?DateTimeImmutable $suspendedAt,
        public ?string $suspensionReason,
    ) {}
}
