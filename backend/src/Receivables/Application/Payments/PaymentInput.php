<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Payments;

/** A payment as typed: date "Y-m-d", method and value in cents (RN-FIN-010). */
final readonly class PaymentInput
{
    public function __construct(
        public ?string $paidOn,
        public ?string $paymentMethod,
        public ?int $amountCents,
    ) {}
}
