<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Infrastructure\Accounts;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\Clinics\Application\ChangeClinicContractor\ChangeClinicContractor;
use OdontoApp\Clinics\Application\RegisterClinic\RegisterClinic;
use OdontoApp\Clinics\Application\RegisterClinic\RegisterClinicCommand;
use OdontoApp\Clinics\Application\UpdateClinicProfile\UpdateClinicProfile;
use OdontoApp\Clinics\Contracts\Accounts\AccountPage;
use OdontoApp\Clinics\Contracts\Accounts\AccountRecord;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\Clinics\Infrastructure\Persistence\PostgresClinicRepository;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * ClinicAccounts for the backoffice: writes through the use cases, reads
 * through clinics.backoffice_accounts on the connection of the request. In the
 * backoffice that is odonto_backoffice; from the application, odonto_app has no
 * grant on the view and the read fails (T-100).
 */
final readonly class PostgresClinicAccounts implements ClinicAccounts
{
    public const string VIEW = 'clinics.backoffice_accounts';

    public function __construct(
        private DatabaseManager $db,
        private RegisterClinic $registerClinic,
        private UpdateClinicProfile $updateProfile,
        private ChangeClinicContractor $changeContractor,
    ) {}

    public function register(ContractorData $contractor, ProfileData $profile): Uuid
    {
        return $this->registerClinic->handle(new RegisterClinicCommand(
            $contractor->type,
            $contractor->legalName,
            $contractor->document,
            $contractor->municipalRegistration,
            $profile->tradeName,
            $profile->commercialPhone,
            $profile->fiscalAddress,
            $profile->commercialAddress,
            $profile->invoiceEmail,
            $profile->timeZone,
        ));
    }

    public function updateProfile(Uuid $clinicId, ProfileData $profile): void
    {
        $this->updateProfile->handle($clinicId, $profile);
    }

    public function changeContractor(Uuid $clinicId, ContractorData $contractor, string $reason): void
    {
        $this->changeContractor->handle($clinicId, $contractor, $reason);
    }

    public function search(string $term, ?array $onlyClinics, int $page, int $perPage): AccountPage
    {
        if ($onlyClinics === []) {
            return new AccountPage([], 0);
        }

        $query = $this->view();

        if ($onlyClinics !== null) {
            $query->whereIn('clinic_id', array_map(static fn (Uuid $id): string => $id->value, $onlyClinics));
        }

        $term = trim($term);
        if ($term !== '') {
            $document = (string) preg_replace('/[\s.\/-]/', '', $term);
            $name = '%'.self::escapeLike($term).'%';

            $query->where(static function (Builder $match) use ($name, $document): void {
                $match->where('trade_name', 'ilike', $name)->orWhere('legal_name', 'ilike', $name);

                if (preg_match('/^[0-9A-Za-z]*[0-9][0-9A-Za-z]*$/D', $document) === 1) {
                    $match->orWhere('document', 'like', self::escapeLike(strtoupper($document)).'%');
                }
            });
        }

        $total = (clone $query)->count();
        $rows = $query->orderBy('trade_name')->orderBy('clinic_id')->forPage(max(1, $page), max(1, $perPage))->get();

        return new AccountPage(array_values(array_map(self::record(...), $rows->all())), $total);
    }

    public function find(Uuid $clinicId): ?AccountRecord
    {
        $row = $this->view()->where('clinic_id', $clinicId->value)->first();

        return $row === null ? null : self::record($row);
    }

    public function ids(): array
    {
        /** @var list<string> $ids */
        $ids = $this->view()->orderBy('registered_at')->orderBy('clinic_id')->pluck('clinic_id')->all();

        return array_map(static fn (string $id): Uuid => new Uuid($id), $ids);
    }

    private function view(): Builder
    {
        return $this->db->connection()->table(self::VIEW);
    }

    private static function record(stdClass $row): AccountRecord
    {
        return new AccountRecord(
            new Uuid($row->clinic_id),
            new ContractorData($row->contractor_type, $row->legal_name, $row->document, $row->municipal_registration),
            new ProfileData(
                $row->trade_name,
                $row->commercial_phone,
                PostgresClinicRepository::addressInput('fiscal', $row),
                PostgresClinicRepository::addressInput('commercial', $row),
                $row->invoice_email,
                $row->time_zone,
            ),
            Timestamp::parse($row->registered_at),
            (int) $row->version,
        );
    }

    /** The term matches as typed: % and _ are not wildcards (and never SQL, which goes as a binding). */
    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
