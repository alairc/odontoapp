<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\CountUsage;

use OdontoApp\ClinicalRecords\Contracts\ExamStorage;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\Patients\Contracts\PatientNumbers;
use OdontoApp\Scheduling\Contracts\AgendaNumbers;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\Port\AccountUsageStore;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsageRecord;

/**
 * Counts what one account uses, for the backoffice (RN-BKO-021, D-095). Each
 * module counts its own, inside the tenant of the clinic; only totals are kept.
 */
#[NoPermissionRequired(reason: 'Run only by the daily routine, with no user (RN-BKO-021).')]
final readonly class CountAccountUsage
{
    public function __construct(
        private ClinicDirectory $directory,
        private PatientNumbers $patients,
        private AgendaNumbers $agenda,
        private ExamStorage $examStorage,
        private AccountUsageStore $usage,
        private TenantContext $tenant,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException CLINIC_NOT_FOUND
     */
    public function handle(Uuid $clinicId): void
    {
        $clinic = $this->directory->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $this->tenant->run(new Tenant($clinicId, $clinic->timeZone), function () use ($clinic): void {
            $this->usage->save(new AccountUsageRecord(
                $this->patients->active(),
                $this->agenda->ofMonth($this->clock->inTimeZone($clinic->timeZone)->today()),
                $this->examStorage->usedBytes(),
                $this->clock->now(),
            ));
        });
    }
}
