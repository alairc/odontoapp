<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

/** How many sign-ups wait for a decision (RN-BKO-030), and how many of them for more than 20 days (RN-ASS-033). */
final readonly class SignupQueue
{
    public function __construct(
        public int $total,
        public int $late,
    ) {}
}
