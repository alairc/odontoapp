<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Limits;

/** The limits of the plan version an account hired (RN-ASS-004). Null is unlimited. */
final readonly class AccountLimits
{
    public function __construct(
        public ?int $maxProfessionals,
        public ?int $maxUsers,
        public ?int $maxExamStorageGb,
    ) {}
}
