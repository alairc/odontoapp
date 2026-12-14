<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Accounts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * An account as the backoffice sees it: its registration data, never data of
 * its patients (RN-BKO-027). The document comes without mask.
 */
final readonly class AccountRecord
{
    public function __construct(
        public Uuid $clinicId,
        public ContractorData $contractor,
        public ProfileData $profile,
        public DateTimeImmutable $registeredAt,
        public int $version,
    ) {}
}
