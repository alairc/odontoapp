<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\RequestSignup;

use OdontoApp\Clinics\Contracts\Accounts\AccountRegistration;
use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Subscriptions\Domain\Signup\SignupClinic;

/**
 * The clinic of a sign-up, checked by the rules of an account. An empty field
 * gets the name the site shows (CA-ASS-011): "informe a razão social", not
 * "preencha este campo"; and an empty address is one violation, not six.
 */
final readonly class SignupClinicInput
{
    public function __construct(private AccountRegistration $registration) {}

    /**
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function check(ContractorData $contractor, ProfileData $profile, string $titularEmail): SignupClinic
    {
        $ownInvoiceEmail = trim($profile->invoiceEmail) !== '';
        $given = new ProfileData(
            $profile->tradeName,
            $profile->commercialPhone,
            $profile->fiscalAddress,
            $profile->commercialAddress,
            $ownInvoiceEmail ? $profile->invoiceEmail : $titularEmail,
            $profile->timeZone,
        );

        try {
            [$checkedContractor, $checkedProfile] = $this->registration->check($contractor, $given);
        } catch (DomainException $error) {
            throw DomainException::businessRule($error->errorCode, $error->getMessage(), ...self::named($error->violations, $given, $ownInvoiceEmail));
        }

        return new SignupClinic(
            $checkedContractor->type,
            $checkedContractor->legalName,
            $checkedContractor->document,
            $checkedContractor->municipalRegistration,
            $checkedProfile->tradeName,
            $checkedProfile->commercialPhone,
            $checkedProfile->fiscalAddress,
            $checkedProfile->commercialAddress,
            $checkedProfile->invoiceEmail,
            (string) $checkedProfile->timeZone,
        );
    }

    /**
     * @param  list<Violation>  $violations
     * @return list<Violation>
     */
    private static function named(array $violations, ProfileData $profile, bool $ownInvoiceEmail): array
    {
        $empty = [
            'fiscal_address' => self::isEmpty($profile->fiscalAddress),
            'commercial_address' => self::isEmpty($profile->commercialAddress),
        ];
        $named = [];

        foreach ($violations as $violation) {
            $field = (string) $violation->field;
            $address = strstr($field, '.', true);

            if ($field === 'invoice_email' && ! $ownInvoiceEmail) {
                // The e-mail of the titular is wrong, and its own field says so.
                continue;
            }

            if ($address !== false && ($empty[$address] ?? false)) {
                $named[$address] = $address === 'fiscal_address'
                    ? new Violation('FISCAL_ADDRESS_REQUIRED', 'Informe o endereço fiscal.', $address)
                    : new Violation('BUSINESS_ADDRESS_REQUIRED', 'Informe o endereço comercial.', $address);

                continue;
            }

            if ($field === 'commercial_phone' && trim($profile->commercialPhone) === '') {
                $named[] = new Violation('PHONE_REQUIRED', 'Informe o telefone comercial.', $field);

                continue;
            }

            $named[] = match ([$field, $violation->code]) {
                ['legal_name', 'TEXT_REQUIRED'] => new Violation('COMPANY_NAME_REQUIRED', 'Informe a razão social.', $field),
                ['trade_name', 'TEXT_REQUIRED'] => new Violation('TRADE_NAME_REQUIRED', 'Informe o nome fantasia.', $field),
                ['municipal_registration', 'TEXT_REQUIRED'] => new Violation('MUNICIPAL_REGISTRATION_REQUIRED', 'Informe a inscrição municipal.', $field),
                default => $violation,
            };
        }

        return array_values($named);
    }

    /** @param  array<string, string|null>  $address */
    private static function isEmpty(array $address): bool
    {
        return trim(implode('', $address)) === '';
    }
}
