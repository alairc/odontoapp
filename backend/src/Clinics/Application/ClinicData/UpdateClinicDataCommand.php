<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\ClinicData;

/**
 * What the titular sends to change the clinic data (RN-IAM-007).
 *
 * @phpstan-type AddressInput array{cep: string, street: string, number: string, complement?: ?string, district: string, city: string, state: string}
 */
final readonly class UpdateClinicDataCommand
{
    /**
     * @param  AddressInput  $commercialAddress
     */
    public function __construct(
        public string $tradeName,
        public string $commercialPhone,
        public array $commercialAddress,
        public string $timeZone,
    ) {}
}
