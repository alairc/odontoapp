<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\ClinicData;

use OdontoApp\Clinics\Application\Logo\ClinicLogoView;
use OdontoApp\Clinics\Domain\Clinic;
use OdontoApp\Clinics\Domain\Logo\ClinicLogo;
use OdontoApp\Clinics\Domain\ValueObject\Address;
use OdontoApp\Shared\Domain\Document\PaperSize;

/**
 * The data of the clinic as the application shows it (RN-IAM-007): what the
 * titular edits and, read only, the contractor of the invoice.
 *
 * @phpstan-import-type ClinicLogoData from ClinicLogoView
 *
 * @phpstan-type AddressView array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}
 */
final readonly class ClinicDataView
{
    /**
     * @param  AddressView  $commercialAddress
     * @param  AddressView  $fiscalAddress
     * @param  ClinicLogoData|null  $logo
     */
    public function __construct(
        public string $tradeName,
        public string $commercialPhone,
        public string $timeZone,
        public array $commercialAddress,
        public string $contractorType,
        public string $legalName,
        public string $document,
        public ?string $municipalRegistration,
        public array $fiscalAddress,
        public string $invoiceEmail,
        public bool $editable,
        public ?array $logo,
        public string $documentPaperSize,
    ) {}

    public static function of(Clinic $clinic, bool $editable, ?ClinicLogo $logo, PaperSize $documentPaperSize): self
    {
        $profile = $clinic->profile();
        $contractor = $clinic->contractor();

        return new self(
            $profile->tradeName->value,
            $profile->commercialPhone->value,
            $profile->timeZone->getName(),
            self::address($profile->commercialAddress),
            $contractor->type->value,
            $contractor->legalName,
            $contractor->documentNumber(),
            $contractor->municipalRegistration?->value,
            self::address($profile->fiscalAddress),
            $profile->invoiceEmail->value,
            $editable,
            $logo === null ? null : ClinicLogoView::of($logo, $profile->timeZone),
            $documentPaperSize->value,
        );
    }

    /**
     * @return AddressView
     */
    private static function address(Address $address): array
    {
        return [
            'cep' => $address->cep->value,
            'street' => $address->street->value,
            'number' => $address->number->value,
            'complement' => $address->complement?->value,
            'district' => $address->district->value,
            'city' => $address->city->value,
            'state' => $address->state->value,
        ];
    }
}
