<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Certificates;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Who marked "O paciente autorizou a inclusão do CID", and when (RN-PRO-043,
 * D-085). The paper carries the patient's own signature.
 */
final readonly class CidConsent
{
    public function __construct(
        public Uuid $by,
        public DateTimeImmutable $at,
    ) {}
}
