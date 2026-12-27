<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/** The quantity of a plan item: a whole number from 1 to 99 (RN-PLA-011). */
final readonly class Quantity
{
    public const int MAX = 99;

    /**
     * @throws DomainException PLAN_ITEM_QUANTITY_INVALID
     */
    public function __construct(public int $value)
    {
        if ($value < 1 || $value > self::MAX) {
            throw DomainException::businessRule('PLAN_ITEM_QUANTITY_INVALID', 'A quantidade vai de 1 a 99.');
        }
    }
}
