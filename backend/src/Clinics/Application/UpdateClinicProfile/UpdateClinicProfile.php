<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\UpdateClinicProfile;

use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\Clinics\Domain\ClinicRepository;
use OdontoApp\Clinics\Domain\ValueObject\ClinicProfile;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The backoffice edits the profile of an account (RN-BKO-022): trade name,
 * phone, both addresses, e-mail of the invoice and time zone. No integration
 * event: the other modules read the account synchronously (T-068).
 */
#[RequiresOperator]
final readonly class UpdateClinicProfile
{
    public function __construct(
        private ClinicDirectory $directory,
        private ClinicRepository $clinics,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, CLINIC_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Uuid $clinicId, ProfileData $data): void
    {
        $operator = $this->operators->operatorId();

        $profile = ClinicProfile::fromInput(
            $data->tradeName,
            $data->commercialPhone,
            $data->fiscalAddress,
            $data->commercialAddress,
            $data->invoiceEmail,
            $data->timeZone,
        );

        $summary = $this->directory->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $this->tenant->run(
            new Tenant($clinicId, $summary->timeZone),
            fn () => $this->transactions->transactional(function () use ($clinicId, $profile, $operator): void {
                $clinic = $this->clinics->get($clinicId);
                $clinic->updateProfile($profile, $this->clock->now());
                $this->clinics->save($clinic);

                $this->audit->record(new AuditEntry('clinics.profile_updated', 'clinics.clinic', $clinicId, $operator));
            }),
        );
    }
}
