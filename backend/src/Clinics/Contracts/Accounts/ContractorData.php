<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Accounts;

/**
 * The contractor of an account as typed in the backoffice (RN-IAM-002,
 * RN-ASS-025a): "company" (legal name, CNPJ, municipal registration) or
 * "individual" (full name, CPF, optional municipal registration).
 */
final readonly class ContractorData
{
    public function __construct(
        public string $type,
        public string $legalName,
        public string $document,
        public ?string $municipalRegistration,
    ) {}
}
