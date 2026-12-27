<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Documents;

/** An installment of the printed plan (RN-PLA-022): proposed for a quote, as it is for an approved plan. */
final readonly class QuoteInstallment
{
    public function __construct(
        public string $label,
        public string $dueDate,
        public string $amount,
        public string $method,
        public bool $cancelled,
    ) {}
}
