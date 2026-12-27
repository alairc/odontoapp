<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis\Port;

use DateTimeImmutable;
use SensitiveParameter;

/** What the e-mail with the anamnesis link says (RN-PRO-018); expiresAt is on the clinic's clock. */
final readonly class AnamnesisLinkLetter
{
    public function __construct(
        public string $email,
        public string $firstName,
        public string $clinicName,
        #[SensitiveParameter] public string $url,
        public DateTimeImmutable $expiresAt,
    ) {}
}
