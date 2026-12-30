<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Signup;

/**
 * The clinic of a sign-up, already checked by the rules of an account
 * (RN-ASS-026): documents and phones without mask. It becomes an account only
 * when an operator approves (RN-ASS-031).
 *
 * @phpstan-type SignupAddress array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}
 */
final readonly class SignupClinic
{
    /**
     * @param  SignupAddress  $fiscalAddress
     * @param  SignupAddress  $commercialAddress
     */
    public function __construct(
        public string $contractorType,
        public string $legalName,
        public string $document,
        public ?string $municipalRegistration,
        public string $tradeName,
        public string $commercialPhone,
        public array $fiscalAddress,
        public array $commercialAddress,
        public string $invoiceEmail,
        public string $timeZone,
    ) {}
}
