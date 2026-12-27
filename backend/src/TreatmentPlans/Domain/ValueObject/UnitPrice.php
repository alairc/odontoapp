<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Money;

/**
 * The unit price of a plan item (RN-PLA-011): from R$ 0,00 up to the
 * catalog's limit of R$ 9.999.999,99 (RN-CAT-015), in cents.
 */
final readonly class UnitPrice
{
    public const int MAX_CENTS = 999_999_999;

    public Money $amount;

    /**
     * @throws DomainException PLAN_ITEM_PRICE_INVALID
     */
    public function __construct(int $cents)
    {
        if ($cents < 0 || $cents > self::MAX_CENTS) {
            throw DomainException::businessRule('PLAN_ITEM_PRICE_INVALID', 'O valor vai de R$ 0,00 a R$ 9.999.999,99.');
        }

        $this->amount = Money::fromCents($cents);
    }
}
