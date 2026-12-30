<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\ValueObject;

/** How much of one limit of the plan is in use (RN-ASS-012). A null limit is unlimited. */
final readonly class LimitUse
{
    /** The screen warns above this share of the limit. */
    public const int WARNING_PERCENT = 80;

    public function __construct(
        public int $used,
        public ?int $limit,
    ) {}

    public function nearLimit(): bool
    {
        return $this->limit !== null && $this->used * 100 > $this->limit * self::WARNING_PERCENT;
    }
}
