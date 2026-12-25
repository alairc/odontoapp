<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain\Documents;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** How each clinic prints its documents (RN-PRO-045, D-085). */
interface DocumentSettingsRepository
{
    /** The paper the clinic chose, or A5 when it never chose. */
    public function paperSizeOf(Uuid $clinicId): PaperSize;

    /** Records the paper the clinic prints on from now on. */
    public function changePaperSize(Uuid $clinicId, PaperSize $paperSize, Uuid $changedBy, DateTimeImmutable $changedAt): void;
}
