<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Money;

/**
 * The price of a procedure in a price table, in cents (RN-CAT-004): from
 * R$ 0,00 to R$ 9.999.999,99. "No price" is not a Price: it is the absence of
 * one, different from R$ 0,00 (RN-CAT-015).
 */
final readonly class Price
{
    public const int MAX_CENTS = 999_999_999;

    public Money $amount;

    /** @throws DomainException PRICE_INVALID */
    public function __construct(int $cents)
    {
        if ($cents < 0 || $cents > self::MAX_CENTS) {
            throw DomainException::businessRule('PRICE_INVALID', 'O preço vai de R$ 0,00 a R$ 9.999.999,99.');
        }

        $this->amount = Money::fromCents($cents);
    }

    public function cents(): int
    {
        return $this->amount->cents;
    }
}
