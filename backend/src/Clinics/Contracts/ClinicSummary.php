<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts;

use DateTimeZone;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The public face of an account: its name in the application and its time zone (RN-IAM-002). */
final readonly class ClinicSummary
{
    public function __construct(
        public Uuid $clinicId,
        public string $tradeName,
        public DateTimeZone $timeZone,
    ) {}
}
