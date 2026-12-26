<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Payments;

/**
 * A change to an installment not paid (RN-FIN-007): the version of the
 * account the user saw, and the due date "Y-m-d" and expected method; a
 * field left out keeps its value.
 */
final readonly class RescheduleInput
{
    public function __construct(
        public int $version,
        public ?string $dueDate,
        public ?string $paymentMethod,
    ) {}
}
