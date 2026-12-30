<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\ValueObject;

/**
 * Who an invoice is for: the fiscal data of the clinic as they were on the day
 * of the issue (RN-ASS-028, RN-ASS-051). Already validated by Clinics.
 *
 * @phpstan-type AddressData array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}
 */
final readonly class BilledParty
{
    /**
     * @param  string  $type  company or individual
     * @param  AddressData  $address
     */
    public function __construct(
        public string $type,
        public string $legalName,
        public string $document,
        public ?string $municipalRegistration,
        public array $address,
        public string $email,
    ) {}

    /**
     * @return array{type: string, legalName: string, document: string, municipalRegistration: ?string, address: AddressData, email: string}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'legalName' => $this->legalName,
            'document' => $this->document,
            'municipalRegistration' => $this->municipalRegistration,
            'address' => $this->address,
            'email' => $this->email,
        ];
    }
}
