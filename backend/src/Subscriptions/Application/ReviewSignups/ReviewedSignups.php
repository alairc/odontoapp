<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ReviewSignups;

/** What a run of the routine did. */
final readonly class ReviewedSignups
{
    public function __construct(
        public int $expired,
        public int $deleted,
        public int $erased,
    ) {}
}
