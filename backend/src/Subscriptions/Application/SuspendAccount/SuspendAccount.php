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
 * Blocks an account, with a reason (RN-BKO-023), with or without a plan. The access
 * ends on the next request of each user (CA-BKO-006); nothing is deleted.
 */
#[RequiresOperator]
final readonly class SuspendAccount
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
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND or ACCOUNT_ALREADY_SUSPENDED
     */
    public function handle(Uuid $clinicId, string $reason): void
    {
        $operator = $this->operators->operatorId();
        $reason = AuditReason::required($reason);
        $timeZone = ($this->directory->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.'))->timeZone;

        $this->tenant->run(
            new Tenant($clinicId, $timeZone),
            fn () => $this->transactions->transactional(function () use ($clinicId, $timeZone, $operator, $reason): void {
                if ($this->suspensions->inForce() !== null) {
                    throw Suspension::alreadySuspended();
                }

                $suspension = new Suspension(Uuid::generate($this->clock), $clinicId, $this->clock->inTimeZone($timeZone)->now(), $reason);
                $this->suspensions->add($suspension);

                $this->audit->record(new AuditEntry('subscriptions.account_suspended', 'subscriptions.suspension', $suspension->id, $operator, ['reason' => $reason]));
            }),
        );
    }
}
