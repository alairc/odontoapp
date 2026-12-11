<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\RegisterClinic;

use OdontoApp\Clinics\Domain\ValueObject\ClinicProfile;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Data of a new account as typed (RN-IAM-002, RN-ASS-026). Validated by the
 * use case, which reports every broken field at once.
 *
 * @phpstan-import-type AddressInput from ClinicProfile
 */
final readonly class RegisterClinicCommand
{
    /**
     * @param  AddressInput  $fiscalAddress
     * @param  AddressInput  $commercialAddress
     */
    public function __construct(
        public string $contractorType,
        public string $legalName,
        public string $document,
        public ?string $municipalRegistration,
        public string $tradeName,
        public string $commercialPhone,
        public array $fiscalAddress,
        public array $commercialAddress,
        public string $invoiceEmail,
        public ?string $timeZone,
        /** Who registered it, for the audit trail (backoffice operator, ADR-0016). */
        public ?Uuid $registeredBy = null,
    ) {}
}
