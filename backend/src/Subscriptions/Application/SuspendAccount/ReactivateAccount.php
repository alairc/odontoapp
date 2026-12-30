<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\SuspendAccount;

use OdontoApp\Clinics\Contracts\ClinicDirectory;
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
use OdontoApp\Subscriptions\Domain\Account\Suspension;
use OdontoApp\Subscriptions\Domain\Account\SuspensionRepository;

/**
 * Lifts the suspension, with a reason (RN-BKO-023). The account goes back to what
 * the dates say: trial, active or delinquent; the trial is not stretched (PRD-009 §8).
 */
#[RequiresOperator]
final readonly class ReactivateAccount
{
    public function __construct(
        private ClinicDirectory $directory,
        private SuspensionRepository $suspensions,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND or ACCOUNT_NOT_SUSPENDED
     */
    public function handle(Uuid $clinicId, string $reason): void
    {
        $operator = $this->operators->operatorId();
        $reason = AuditReason::required($reason);
        $timeZone = ($this->directory->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.'))->timeZone;

        $this->tenant->run(
            new Tenant($clinicId, $timeZone),
            fn () => $this->transactions->transactional(function () use ($timeZone, $operator, $reason): void {
                $suspension = $this->suspensions->inForce() ?? throw Suspension::notSuspended();
                $suspension->lift($reason, $this->clock->inTimeZone($timeZone)->now());
                $this->suspensions->saveLift($suspension);

                $this->audit->record(new AuditEntry('subscriptions.account_reactivated', 'subscriptions.suspension', $suspension->id, $operator, ['reason' => $reason]));
            }),
        );
    }
}
