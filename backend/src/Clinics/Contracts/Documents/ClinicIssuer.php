<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Documents;

/**
 * Who receives on a receipt (RN-FIN-016): the contractor of the account,
 * its legal name (or full name, for an individual) and its CNPJ or CPF,
 * formatted (RN-IAM-002).
 */
final readonly class ClinicIssuer
{
    /**
     * @param  'CNPJ'|'CPF'  $documentKind
     */
    public function __construct(
        public string $legalName,
        public string $documentKind,
        public string $document,
    ) {}

    /** "Clínica Sorriso Vivo Ltda · CNPJ 12.345.678/0001-95". */
    public function line(): string
    {
        return "{$this->legalName} · {$this->documentKind} {$this->document}";
    }
}
