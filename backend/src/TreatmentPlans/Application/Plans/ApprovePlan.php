<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Receivables\Contracts\Permissions as ReceivablesPermissions;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Events\V1\TreatmentPlanApproved;
use OdontoApp\TreatmentPlans\Contracts\Permissions;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanApproval;

/**
 * Approves a budget, by whoever may edit it (RN-PLA-021, RN-PLA-025), even
 * expired (RN-PLA-026): items and value are fixed, and the installments,
 * checked by the financial module's rules (RN-FIN-001 to RN-FIN-006), go out
 * in treatment_plans.plan_approved.v1 through the outbox, in the same
 * transaction (rule 6). A down payment records a payment, so it also needs
 * payments.manage (RN-FIN-004, RN-FIN-009).
 *
 * @phpstan-import-type PlanData from PlanView
 */
#[RequiresPermission(Permissions::PLANS_EDIT_ANY)]
final readonly class ApprovePlan
{
    public function __construct(
        private Authorizer $authorizer,
        private PlansDesk $desk,
        private TreatmentPlanRepository $plans,
        private InstallmentSchedules $schedules,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return PlanData
     *
     * @throws DomainException PLAN_NOT_FOUND, FORBIDDEN, VERSION_CONFLICT, PLAN_NOT_DRAFT or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $planId, ApprovalInput $input): array
    {
        return $this->transactions->transactional(function () use ($actor, $planId, $input): array {
            $plan = $this->desk->get($planId);
            $this->authorizer->check($actor, new Permission(Permissions::PLANS_EDIT_ANY), $plan);

            if ($input->downPayment) {
                $this->authorizer->check($actor, new Permission(ReceivablesPermissions::PAYMENTS_MANAGE));
            }

            $plan->assertVersion($input->version);
            $plan->assertDraft();

            $violations = new Violations;
            $violations->collectAll(static fn () => $plan->assertApprovable());
            $total = $plan->total()->cents;
            $installments = $violations->collectAll(fn (): array => $input->installments === null
                ? $this->schedules->propose($total, $input->installmentsCount, $input->firstDueDate, $input->paymentMethod, $input->downPayment)
                : $this->schedules->check($total, $input->installments, $input->paymentMethod, $input->downPayment));
            $violations->throwIfAny();

            /** @var list<array{number: int, amount_cents: int, due_date: string, payment_method: string}> $installments */
            /** @var string $method checked by the schedules */
            $method = $input->paymentMethod;
            $now = $this->clock->now();
            $plan->approve($input->version, new PlanApproval($actor->userId, $now, $method, count($installments), $input->downPayment));
            $this->plans->save($plan);

            $terms = $plan->terms();
            $this->events->publish(new TreatmentPlanApproved(
                Uuid::generate($this->clock),
                $now,
                $plan->id(),
                $plan->patientId(),
                (string) $plan->number(),
                $terms->responsibleId,
                $terms->priceTableId,
                $total,
                $this->clock->today()->format('Y-m-d'),
                $actor->userId,
                $method,
                $input->downPayment,
                $installments,
            ));

            $this->audit->record(new AuditEntry('treatment.plan_approved', 'treatment.plan', $plan->id(), $actor->userId, [
                'patient_id' => $plan->patientId()->value,
                'number' => (string) $plan->number(),
                'total_cents' => $total,
                'installments_count' => count($installments),
                'down_payment' => $input->downPayment,
            ]));

            return $this->desk->view($plan, $actor);
        });
    }
}
