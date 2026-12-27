<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis\Port;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

final readonly class AnamnesisLinkLocation
{
    public function __construct(
        public Uuid $linkId,
        public Uuid $clinicId,
    ) {}
}
