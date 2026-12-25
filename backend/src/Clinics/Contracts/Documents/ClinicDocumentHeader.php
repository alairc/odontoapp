<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Documents;

use OdontoApp\Shared\Domain\Document\PaperSize;

/**
 * What a clinical document prints about the clinic (RN-PRO-044) and the
 * paper it prints on (RN-PRO-045), as the clinic has them now. An issued
 * document keeps its own copy of the texts (RN-PRO-049).
 */
final readonly class ClinicDocumentHeader
{
    public function __construct(
        public string $tradeName,
        public string $commercialPhone,
        public DocumentAddress $address,
        public PaperSize $paperSize,
    ) {}
}
