<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Certificates;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * What an issued document prints, kept as it was on the day it was issued
 * (RN-PRO-049): the patient, the Professional with the CRO/UF, the clinic
 * (trade name, commercial address with the city, phone) and the date of the
 * document. The logo and the A5/A4 format are read when the PDF is made.
 */
final readonly class IssuedData
{
    /**
     * @param  string  $documentDate  "YYYY-MM-DD", the day it was issued in the clinic's time zone
     *
     * @throws DomainException PROFESSIONAL_LICENSE_REQUIRED without a CRO/UF (CA-PRO-005)
     */
    public function __construct(
        public string $patientName,
        public string $professionalName,
        public string $licenseNumber,
        public string $licenseState,
        public string $clinicName,
        public string $clinicAddress,
        public string $clinicCity,
        public string $clinicState,
        public ?string $clinicPhone,
        public string $documentDate,
    ) {
        if (trim($licenseNumber) === '' || trim($licenseState) === '') {
            throw self::licenseRequired();
        }
    }

    public static function licenseRequired(): DomainException
    {
        return DomainException::businessRule('PROFESSIONAL_LICENSE_REQUIRED', 'Cadastre o CRO/UF do profissional para emitir o documento.');
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'patient_name' => $this->patientName,
            'professional_name' => $this->professionalName,
            'license_number' => $this->licenseNumber,
            'license_state' => $this->licenseState,
            'clinic_name' => $this->clinicName,
            'clinic_address' => $this->clinicAddress,
            'clinic_city' => $this->clinicCity,
            'clinic_state' => $this->clinicState,
            'clinic_phone' => $this->clinicPhone,
            'document_date' => $this->documentDate,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data  what toArray() gave, read back from storage
     */
    public static function fromArray(array $data): self
    {
        $text = static fn (string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';

        return new self(
            $text('patient_name'),
            $text('professional_name'),
            $text('license_number'),
            $text('license_state'),
            $text('clinic_name'),
            $text('clinic_address'),
            $text('clinic_city'),
            $text('clinic_state'),
            is_string($data['clinic_phone'] ?? null) ? $data['clinic_phone'] : null,
            $text('document_date'),
        );
    }
}
