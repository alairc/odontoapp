<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\RegisterClinic;

use OdontoApp\Clinics\Contracts\Events\V1\ClinicRegistered as ClinicRegisteredV1;
use OdontoApp\Clinics\Domain\Clinic;
use OdontoApp\Clinics\Domain\ClinicRepository;
use OdontoApp\Clinics\Domain\ValueObject\ClinicProfile;
use OdontoApp\Clinics\Domain\ValueObject\Contractor;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Registers a new account (RN-IAM-002, RN-IAM-003, RN-BKO-020). Only an operator
 * of the backoffice does it; in phase 2 the account is born active (D-033) and
 * the titular comes from IdentityAccess.
 *
 * The clinic is saved from inside its own tenant: its row, the integration event
 * and the audit entry all carry the new clinic_id and pass RLS (ADR-0004), in one
 * transaction.
 */
#[RequiresOperator]
final readonly class RegisterClinic
{
    public function __construct(
        private ClinicRepository $clinics,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @return Uuid the new clinic_id
     *
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED with every broken field, or CLINIC_DOCUMENT_IN_USE
     */
    public function handle(RegisterClinicCommand $command): Uuid
    {
        $operator = $this->operators->operatorId();
        $violations = new Violations;

        $contractor = $violations->collectAll(static fn (): Contractor => Contractor::fromInput(
            $command->contractorType,
            $command->legalName,
            $command->document,
            $command->municipalRegistration,
        ));

        $profile = $violations->collectAll(static fn (): ClinicProfile => ClinicProfile::fromInput(
            $command->tradeName,
            $command->commercialPhone,
            $command->fiscalAddress,
            $command->commercialAddress,
            $command->invoiceEmail,
            $command->timeZone,
        ));

        $violations->throwIfAny();

        /** @var Contractor $contractor */
        /** @var ClinicProfile $profile */
        $id = Uuid::generate($this->clock);

        return $this->tenant->run(
            new Tenant($id, $profile->timeZone),
            fn (): Uuid => $this->transactions->transactional(function () use ($id, $contractor, $profile, $operator): Uuid {
                $now = $this->clock->now();
                $clinic = Clinic::register($id, $contractor, $profile, Uuid::generate($this->clock), $now);

                $this->clinics->add($clinic);
                $clinic->releaseEvents();

                $this->events->publish(new ClinicRegisteredV1(
                    Uuid::generate($this->clock),
                    $now,
                    $id,
                    $profile->tradeName->value,
                    $profile->timeZone->getName(),
                    $profile->commercialAddress->city->value,
                    $profile->commercialAddress->state->value,
                ));

                $this->audit->record(new AuditEntry(
                    'clinics.clinic_registered',
                    'clinics.clinic',
                    $id,
                    $operator,
                    ['contractor_type' => $contractor->type->value],
                ));

                return $id;
            }),
        );
    }
}
