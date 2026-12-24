<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Accounts;

/**
 * The profile of an account as typed in the backoffice (RN-IAM-002,
 * RN-ASS-026, RN-ASS-029): what the application and the patients see.
 *
 * @phpstan-type AddressData array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}
 */
final readonly class ProfileData
{
    /**
     * @param  AddressData  $fiscalAddress
     * @param  AddressData  $commercialAddress
     * @param  string|null  $timeZone  null for America/Sao_Paulo (RN-GER-003)
     */
    public function __construct(
        public string $tradeName,
        public string $commercialPhone,
        public array $fiscalAddress,
        public array $commercialAddress,
        public string $invoiceEmail,
        public ?string $timeZone,
    ) {}
}
