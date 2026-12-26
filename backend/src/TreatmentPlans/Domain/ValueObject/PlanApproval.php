<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\ValueObject;

use DateTimeImmutable;
use InvalidArgumentException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The payment terms informed on approval (RN-PLA-021): the plan's method, how
 * many installments and whether the first one was paid on the spot
 * (RN-FIN-004). The installments themselves belong to the financial module.
 */
final readonly class PlanApproval
{
    public function __construct(
        public Uuid $by,
        public DateTimeImmutable $at,
        public string $paymentMethod,
        public int $installmentsCount,
        public bool $downPayment,
    ) {
        if ($installmentsCount < 1) {
            throw new InvalidArgumentException("An approved plan has at least one installment, got {$installmentsCount}.");
        }
    }
}
