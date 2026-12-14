<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\ChangeClinicContractor;

use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\Clinics\Domain\ClinicRepository;
use OdontoApp\Clinics\Domain\ValueObject\Contractor;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditReason;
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
 * Changes the contractor of an account: type, legal name, CPF/CNPJ and
 * municipal registration (RN-ASS-028). Only the backoffice, with a reason and a
 * fresh second factor (RN-BKO-016). The new document is one per platform too
 * (RN-ASS-022, T-061).
 */
#[RequiresOperator(stepUp: true)]
final readonly class ChangeClinicContractor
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
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, VALIDATION_FAILED, CLINIC_NOT_FOUND,
     *                         CLINIC_DOCUMENT_IN_USE or VERSION_CONFLICT
     */
    public function handle(Uuid $clinicId, ContractorData $data, string $reason): void
    {
        $operator = $this->operators->operatorId(stepUp: true);
        $reason = AuditReason::required($reason);

        $contractor = Contractor::fromInput($data->type, $data->legalName, $data->document, $data->municipalRegistration);

        $summary = $this->directory->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $this->tenant->run(
            new Tenant($clinicId, $summary->timeZone),
            fn () => $this->transactions->transactional(function () use ($clinicId, $contractor, $operator, $reason): void {
                $clinic = $this->clinics->get($clinicId);
                $from = $clinic->contractor()->type;
                $clinic->changeContractor($contractor, $this->clock->now());
                $this->clinics->save($clinic);

                $this->audit->record(new AuditEntry('clinics.contractor_changed', 'clinics.clinic', $clinicId, $operator, [
                    'from_type' => $from->value,
                    'to_type' => $contractor->type->value,
                    'reason' => $reason,
                ]));
            }),
        );
    }
}
