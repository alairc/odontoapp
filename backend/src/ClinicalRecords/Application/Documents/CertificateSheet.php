<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Documents;

use OdontoApp\Shared\Application\Documents\Letterhead;

/**
 * What the certificate prints (RN-PRO-043, RN-PRO-044), from what it kept
 * when it was issued (RN-PRO-049).
 */
final readonly class CertificateSheet
{
    /**
     * @param  bool  $withCid  the text carries an ICD code: the patient signs the consent line (RN-PRO-043)
     * @param  string  $placeAndDate  "{cidade}, dd/mm/aaaa"
     */
    public function __construct(
        public Letterhead $letterhead,
        public string $text,
        public bool $withCid,
        public Signature $signature,
        public string $placeAndDate,
    ) {}
}
