<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Discount;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanText;

/**
 * What a draft says besides its items (RN-PLA-001, 003, 004, 012, 022): the
 * responsible Professional, the price table, the date, the notes, how many
 * days the budget is valid and the discount.
 */
final readonly class PlanTerms
{
    public const int DEFAULT_VALIDITY_DAYS = 30;

    public const int MAX_VALIDITY_DAYS = 365;

    public function __construct(
        public Uuid $responsibleId,
        public Uuid $priceTableId,
        public DateTimeImmutable $planDate,
        public ?PlanText $notes,
        public int $validityDays,
        public ?Discount $discount,
    ) {}
}
