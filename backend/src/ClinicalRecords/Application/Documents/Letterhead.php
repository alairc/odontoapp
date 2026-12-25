<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Documents;

/**
 * The top of a printed document (RN-PRO-044): the clinic's trade name,
 * commercial address and phone, and its logo carried inline (ADR-0008 §3).
 */
final readonly class Letterhead
{
    /**
     * @param  string|null  $logoDataUri  a data: URI, or null when the clinic has no logo
     */
    public function __construct(
        public string $clinicName,
        public string $address,
        public ?string $phone,
        public ?string $logoDataUri,
    ) {}
}
