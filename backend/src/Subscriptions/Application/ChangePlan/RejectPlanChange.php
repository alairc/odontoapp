<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ChangePlan;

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
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequestRepository;

/** Refuses a request to change plans, with an internal reason (RN-ASS-070). The plan stays as it is. */
#[RequiresOperator]
final readonly class RejectPlanChange
{
    public function __construct(
        private ClinicDirectory $directory,
        private PlanChangeRequestRepository $requests,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND, PLAN_CHANGE_NOT_FOUND or PLAN_CHANGE_NOT_OPEN
     */
    public function handle(Uuid $clinicId, Uuid $requestId, string $reason): void
    {
        $operator = $this->operators->operatorId();
        $reason = AuditReason::required($reason);
        $clinic = $this->directory->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $this->tenant->run(new Tenant($clinicId, $clinic->timeZone), fn () => $this->transactions->transactional(function () use ($requestId, $reason, $operator): void {
            $request = $this->requests->getForUpdate($requestId);
            $request->reject($reason, $this->clock->now());
            $this->requests->save($request);
            $this->audit->record(new AuditEntry('subscriptions.plan_change_rejected', 'subscriptions.plan_change_request', $request->id(), $operator, [
                'plan_id' => $request->plan()->planId->value,
                'reason' => $reason,
            ]));
        }));
    }
}
