<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Clinics of the current tenant. Under RLS (ADR-0004), a clinic is only visible
 * from inside its own tenant.
 */
interface ClinicRepository
{
    /**
     * Saves a new clinic.
     *
     * @throws DomainException CLINIC_DOCUMENT_IN_USE (409) when another account has the same CNPJ/CPF (RN-ASS-022)
     */
    public function add(Clinic $clinic): void;

    /**
     * Saves a changed clinic, checking the version it was read with.
     *
     * @throws DomainException VERSION_CONFLICT (409), or CLINIC_DOCUMENT_IN_USE (409) for a document of another account
     */
    public function save(Clinic $clinic): void;

    /**
     * @throws DomainException CLINIC_NOT_FOUND (404), also for a clinic of another account (RN-IAM-001)
     */
    public function get(Uuid $id): Clinic;
}
