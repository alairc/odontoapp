<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

/**
 * The cancellation of an approved plan as typed (RN-PLA-040, RN-PLA-041):
 * the version seen, the reason, and how what was paid splits: the refund,
 * with its day and method, and the retention, with its reason. Amounts left
 * out are zero.
 */
final readonly class CancellationInput
{
    public function __construct(
        public int $version,
        public ?string $reason,
        public ?int $refundCents,
        public ?string $refundedOn,
        public ?string $refundMethod,
        public ?int $retainedCents,
        public ?string $retentionReason,
    ) {}
}
