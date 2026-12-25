<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Documents;

/** The line the Professional signs, with the name and the CRO/UF under it (RN-PRO-044). */
final readonly class Signature
{
    public function __construct(
        public string $name,
        public string $license,
    ) {}

    /** "CRO-SP 12345", as the IdentityAccess contract writes it. */
    public static function of(string $name, string $croNumber, string $croState): self
    {
        return new self($name, "CRO-{$croState} {$croNumber}");
    }
}
