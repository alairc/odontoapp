<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Clinics\Domain\Clinic;
use OdontoApp\Clinics\Domain\ClinicRepository;
use OdontoApp\Clinics\Domain\ValueObject\Address;
use OdontoApp\Clinics\Domain\ValueObject\ClinicProfile;
use OdontoApp\Clinics\Domain\ValueObject\Contractor;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/**
 * clinics.clinics on the application connection: RLS shows only the clinic of
 * the current tenant (ADR-0004), so get() of another account is "not found".
 */
final readonly class PostgresClinicRepository implements ClinicRepository
{
    public const string TABLE = 'clinics.clinics';

    private const string DOCUMENT_UNIQUE = 'clinics_document_unique';

    public function __construct(private DatabaseManager $db) {}

    public function add(Clinic $clinic): void
    {
        $contractor = $clinic->contractor();
        $profile = $clinic->profile();
        $registeredAt = Timestamp::of($clinic->registeredAt());

        try {
            $this->db->connection()->table(self::TABLE)->insert([
                'clinic_id' => $clinic->id()->value,
                ...self::dataColumns($contractor, $profile),
                'version' => 1,
                'registered_at' => $registeredAt,
                'updated_at' => $registeredAt,
            ]);
        } catch (UniqueConstraintViolationException $error) {
            throw self::documentInUse($error);
        }

        $clinic->markPersisted();
    }

    public function save(Clinic $clinic): void
    {
        try {
            $updated = $this->db->connection()->table(self::TABLE)
                ->where('clinic_id', $clinic->id()->value)
                ->where('version', $clinic->version())
                ->update([
                    ...self::dataColumns($clinic->contractor(), $clinic->profile()),
                    'version' => $clinic->version() + 1,
                    'updated_at' => Timestamp::of($clinic->updatedAt()),
                ]);
        } catch (UniqueConstraintViolationException $error) {
            throw self::documentInUse($error);
        }

        if ($updated !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }

        $clinic->markPersisted();
    }

    /**
     * @return array<string, string|null>
     */
    private static function dataColumns(Contractor $contractor, ClinicProfile $profile): array
    {
        return [
            'contractor_type' => $contractor->type->value,
            'legal_name' => $contractor->legalName,
            'document' => $contractor->documentNumber(),
            'municipal_registration' => $contractor->municipalRegistration?->value,
            'trade_name' => $profile->tradeName->value,
            'commercial_phone' => $profile->commercialPhone->value,
            'invoice_email' => $profile->invoiceEmail->value,
            'time_zone' => $profile->timeZone->getName(),
            ...self::addressColumns('fiscal', $profile->fiscalAddress),
            ...self::addressColumns('commercial', $profile->commercialAddress),
        ];
    }

    private static function documentInUse(UniqueConstraintViolationException $error): DomainException|UniqueConstraintViolationException
    {
        if (str_contains($error->getMessage(), self::DOCUMENT_UNIQUE)) {
            return DomainException::conflict('CLINIC_DOCUMENT_IN_USE', 'Já existe uma conta com este CNPJ/CPF.');
        }

        return $error;
    }

    public function get(Uuid $id): Clinic
    {
        $row = $this->db->connection()->table(self::TABLE)->where('clinic_id', $id->value)->first();

        if ($row === null) {
            throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');
        }

        $contractor = Contractor::fromInput($row->contractor_type, $row->legal_name, $row->document, $row->municipal_registration);
        $profile = ClinicProfile::fromInput(
            $row->trade_name,
            $row->commercial_phone,
            self::addressInput('fiscal', $row),
            self::addressInput('commercial', $row),
            $row->invoice_email,
            $row->time_zone,
        );

        return Clinic::restore($id, $contractor, $profile, Timestamp::parse($row->registered_at), Timestamp::parse($row->updated_at), (int) $row->version);
    }

    /**
     * @return array<string, string|null>
     */
    private static function addressColumns(string $kind, Address $address): array
    {
        return [
            "{$kind}_cep" => $address->cep->value,
            "{$kind}_street" => $address->street->value,
            "{$kind}_number" => $address->number->value,
            "{$kind}_complement" => $address->complement?->value,
            "{$kind}_district" => $address->district->value,
            "{$kind}_city" => $address->city->value,
            "{$kind}_state" => $address->state->value,
        ];
    }

    /**
     * @return array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}
     */
    public static function addressInput(string $kind, object $row): array
    {
        return [
            'cep' => $row->{"{$kind}_cep"},
            'street' => $row->{"{$kind}_street"},
            'number' => $row->{"{$kind}_number"},
            'complement' => $row->{"{$kind}_complement"},
            'district' => $row->{"{$kind}_district"},
            'city' => $row->{"{$kind}_city"},
            'state' => $row->{"{$kind}_state"},
        ];
    }
}
