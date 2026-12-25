<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Certificates;

/**
 * What the certificate is for (RN-PRO-043, D-085): labour (the default),
 * school, or another purpose written by the user.
 */
enum CertificatePurpose: string
{
    case Work = 'work';
    case School = 'school';
    case Other = 'other';

    /** How the purpose reads in "Atesto, para fins …" (labour and school; another one brings its own text). */
    public function phrase(): ?string
    {
        return match ($this) {
            self::Work => 'trabalhistas',
            self::School => 'escolares',
            self::Other => null,
        };
    }
}
