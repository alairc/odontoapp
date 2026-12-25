<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Certificates;

/** What the user typed for a certificate draft (RN-PRO-043), as it came. */
final readonly class CertificateInput
{
    public function __construct(
        public ?string $professionalId,
        public ?string $date,
        public ?string $startTime,
        public ?string $endTime,
        public ?int $leaveDays,
        public ?string $purpose,
        public ?string $otherPurpose,
        public ?string $cid,
        public bool $cidConsent,
    ) {}
}
