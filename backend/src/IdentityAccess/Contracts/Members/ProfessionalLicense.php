<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Members;

/**
 * A professional as a clinical document prints them (RN-PRO-044): name and
 * registration in the regional council (CRO number and state, RN-IAM-016).
 */
final readonly class ProfessionalLicense
{
    public function __construct(
        public string $name,
        public string $croNumber,
        public string $croState,
    ) {}

    /** "CRO-PR 12345". */
    public function label(): string
    {
        return "CRO-{$this->croState} {$this->croNumber}";
    }
}
