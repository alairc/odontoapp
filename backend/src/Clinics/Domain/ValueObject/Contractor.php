<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain\ValueObject;

use OdontoApp\Clinics\Domain\ContractorType;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Cnpj;
use OdontoApp\Shared\Domain\ValueObject\Cpf;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\PersonName;

/**
 * The contractor of the account (RN-IAM-002, RN-ASS-025a, RN-ASS-026, D-011, D-013):
 *
 * - company: legal name (razão social), valid CNPJ and municipal registration;
 * - individual: full name, valid CPF and an optional municipal registration.
 *
 * The legal name is what goes on the invoice of the subscription.
 */
final readonly class Contractor
{
    public const int LEGAL_NAME_MAX_LENGTH = 150;

    private function __construct(
        public ContractorType $type,
        public string $legalName,
        public Cnpj|Cpf $document,
        public ?MunicipalRegistration $municipalRegistration,
    ) {}

    /**
     * @throws DomainException VALIDATION_FAILED with a violation per broken field
     */
    public static function fromInput(string $type, string $legalName, string $document, ?string $municipalRegistration): self
    {
        $violations = new Violations;
        $kind = ContractorType::tryFrom($type);

        if ($kind === null) {
            $violations->add(new Violation('CONTRACTOR_TYPE_INVALID', 'Escolha pessoa jurídica ou pessoa física.', 'contractor_type'));
            $violations->throwIfAny();
        }

        /** @var ContractorType $kind */
        $isCompany = $kind === ContractorType::Company;

        $name = $violations->collect('legal_name', static fn (): string => $isCompany
            ? (new FreeText($legalName, self::LEGAL_NAME_MAX_LENGTH))->value
            : (new PersonName($legalName))->value);

        $number = $violations->collect('document', static fn (): Cnpj|Cpf => $isCompany ? new Cnpj($document) : new Cpf($document));

        $registration = $violations->collect('municipal_registration', static fn (): ?MunicipalRegistration => $isCompany || trim($municipalRegistration ?? '') !== ''
            ? new MunicipalRegistration($municipalRegistration ?? '')
            : null);

        $violations->throwIfAny();

        /** @var string $name */
        /** @var Cnpj|Cpf $number */
        return new self($kind, $name, $number, $registration);
    }

    /** CNPJ or CPF without mask: the key of RN-ASS-022 (one account per document). */
    public function documentNumber(): string
    {
        return $this->document->value;
    }
}
