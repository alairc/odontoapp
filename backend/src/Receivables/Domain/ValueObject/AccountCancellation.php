<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\ValueObject;

use DateTimeImmutable;
use InvalidArgumentException;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The plan was cancelled (RN-PLA-040): the day in the clinic, by whom, and
 * how what was paid split between refund and retention (RN-PLA-041).
 */
final readonly class AccountCancellation
{
    public function __construct(
        public DateTimeImmutable $cancelledOn,
        public Uuid $by,
        public Money $refund,
        public Money $retained,
    ) {
        if ($refund->isNegative() || $retained->isNegative()) {
            throw new InvalidArgumentException('Refund and retention are never negative.');
        }
    }
}
