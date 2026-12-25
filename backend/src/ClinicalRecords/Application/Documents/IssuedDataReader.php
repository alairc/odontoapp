<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Documents;

use OdontoApp\ClinicalRecords\Domain\Documents\IssuedData;
use OdontoApp\Clinics\Contracts\Documents\ClinicDocumentHeaders;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What a document keeps when it is issued (RN-PRO-049), read now: the
 * patient's name, the Professional with the CRO/UF (CA-PRO-005), the clinic's
 * trade name, commercial address and phone, and today in the clinic.
 */
final readonly class IssuedDataReader
{
    public function __construct(
        private ClinicProfessionals $professionals,
        private ClinicPatients $patients,
        private ClinicDocumentHeaders $headers,
        private TenantContext $tenant,
        private Clock $clock,
    ) {}

    /**
     * @param  DomainException  $notFound  thrown when the patient is no longer an active patient of the clinic
     *
     * @throws DomainException PROFESSIONAL_LICENSE_REQUIRED, or $notFound
     */
    public function read(Uuid $professionalId, Uuid $patientId, DomainException $notFound): IssuedData
    {
        $license = $this->professionals->licenseOf($professionalId) ?? throw IssuedData::licenseRequired();
        $patientName = $this->patients->activeNames([$patientId])[$patientId->value] ?? throw $notFound;
        $header = $this->headers->header($this->tenant->clinicId());

        return new IssuedData(
            $patientName,
            $license->name,
            $license->croNumber,
            $license->croState,
            $header->tradeName,
            $header->address->line(),
            $header->address->city,
            $header->address->state,
            $header->commercialPhone,
            $this->clock->today()->format('Y-m-d'),
        );
    }
}
