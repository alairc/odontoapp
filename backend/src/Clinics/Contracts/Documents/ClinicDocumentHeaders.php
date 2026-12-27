<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Documents;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The header of the documents of a clinic, for the modules that print them
 * (rule 1; RN-PRO-022, RN-PRO-044, RN-PRO-045). Read under the clinic's
 * tenant: another clinic is never found (ADR-0004).
 */
interface ClinicDocumentHeaders
{
    /**
     * The name, phone and commercial address of the clinic, and its paper.
     *
     * @throws DomainException CLINIC_NOT_FOUND
     */
    public function header(Uuid $clinicId): ClinicDocumentHeader;

    /**
     * The contractor of the account, for a receipt (RN-FIN-016).
     *
     * @throws DomainException CLINIC_NOT_FOUND
     */
    public function issuer(Uuid $clinicId): ClinicIssuer;

    /**
     * The clinic's logo, or null when it has none (D-082). Read from the file
     * storage: call it only to print.
     *
     * @throws DomainException FILE_STORAGE_UNAVAILABLE (503) when the storage fails
     */
    public function logo(Uuid $clinicId): ?DocumentImage;
}
