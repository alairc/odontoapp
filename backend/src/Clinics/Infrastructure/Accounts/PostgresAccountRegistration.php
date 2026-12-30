<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Infrastructure\Accounts;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Clinics\Contracts\Accounts\AccountRegistration;
use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\Clinics\Domain\StateTimeZone;
use OdontoApp\Clinics\Domain\ValueObject\Address;
use OdontoApp\Clinics\Domain\ValueObject\ClinicProfile;
use OdontoApp\Clinics\Domain\ValueObject\Contractor;
use OdontoApp\Shared\Domain\Error\Violations;

/** The document is looked up through clinics.document_in_use, which only says yes or no (ADR-0004 §5). */
final readonly class PostgresAccountRegistration implements AccountRegistration
{
    public function __construct(private DatabaseManager $db) {}

    public function check(ContractorData $contractor, ProfileData $profile): array
    {
        $violations = new Violations;

        $checkedContractor = $violations->collectAll(static fn (): Contractor => Contractor::fromInput(
            $contractor->type,
            $contractor->legalName,
            $contractor->document,
            $contractor->municipalRegistration,
        ));
        $checkedProfile = $violations->collectAll(static fn (): ClinicProfile => ClinicProfile::fromInput(
            $profile->tradeName,
            $profile->commercialPhone,
            $profile->fiscalAddress,
            $profile->commercialAddress,
            $profile->invoiceEmail,
            $profile->timeZone ?? StateTimeZone::of($profile->commercialAddress['state']),
        ));

        $violations->throwIfAny();

        /** @var Contractor $checkedContractor */
        /** @var ClinicProfile $checkedProfile */
        return [
            new ContractorData(
                $checkedContractor->type->value,
                $checkedContractor->legalName,
                $checkedContractor->documentNumber(),
                $checkedContractor->municipalRegistration?->value,
            ),
            new ProfileData(
                $checkedProfile->tradeName->value,
                $checkedProfile->commercialPhone->value,
                self::address($checkedProfile->fiscalAddress),
                self::address($checkedProfile->commercialAddress),
                $checkedProfile->invoiceEmail->value,
                $checkedProfile->timeZone->getName(),
            ),
        ];
    }

    public function documentInUse(string $document): bool
    {
        return (bool) $this->db->connection()->scalar('select clinics.document_in_use(?)', [$document]);
    }

    /**
     * @return array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}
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
