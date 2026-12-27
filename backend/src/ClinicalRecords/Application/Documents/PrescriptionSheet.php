<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Documents;

use OdontoApp\Shared\Application\Documents\Letterhead;

/**
 * What the prescription prints (RN-PRO-042, RN-PRO-044), from what it kept
 * when it was issued (RN-PRO-049): the items of internal and of external use
 * in sections of their own (CA-PRO-004), each numbered from 1.
 */
final readonly class PrescriptionSheet
{
    /**
     * @param  string  $date  the day it was issued, "dd/mm/aaaa"
     * @param  list<PrintedItem>  $internal
     * @param  list<PrintedItem>  $external
     * @param  string  $placeAndDate  "{cidade}, dd/mm/aaaa"
     */
    public function __construct(
        public Letterhead $letterhead,
        public string $patientName,
        public string $date,
        public array $internal,
        public array $external,
        public ?string $guidance,
        public Signature $signature,
        public string $placeAndDate,
    ) {}
}
