<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Accounts;

use DateTimeImmutable;

/**
 * What the welcome e-mail of an approved sign-up says about the subscription
 * (RN-ASS-031): the last day of the trial or, for a document that already had
 * one (RN-ASS-041), the day of the first invoice. Neither when the account has
 * no plan yet, or the plan is free.
 */
final readonly class TitularWelcome
{
    public function __construct(
        public ?DateTimeImmutable $trialEndsOn = null,
        public ?DateTimeImmutable $firstInvoiceOn = null,
    ) {}
}
