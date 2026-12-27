<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Receivables\Contracts\PlanAccounts;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Events\V1\PlanRefundRegistered;
use OdontoApp\TreatmentPlans\Contracts\Events\V1\TreatmentPlanCancelled;
use OdontoApp\TreatmentPlans\Contracts\Permissions;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanRefund;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanText;

/**
 * Cancels an approved plan with a reason, by its responsible or with
 * plans.delete_any (RN-PLA-040). What was paid, as the financial module
 * knows it, splits in the same step between refund (day not in the future,
 * method of RN-FIN-005) and retention (with a reason): the sum is what was
 * paid (RN-PLA-041). treatment_plans.plan_cancelled.v1 makes the financial
 * module cancel the installments not settled, and a refund also goes out as
 * treatment_plans.plan_refund_registered.v1, both through the outbox in the
 * same transaction (rule 6).
 *
 * @phpstan-import-type PlanData from PlanView
 */
#[RequiresPermission(Permissions::PLANS_DELETE_ANY)]
final readonly class CancelPlan
{
    public function __construct(
        private Authorizer $authorizer,
        private PlansDesk $desk,
        private TreatmentPlanRepository $plans,
        private PlanAccounts $accounts,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return PlanData
     *
     * @throws DomainException PLAN_NOT_FOUND, FORBIDDEN, VERSION_CONFLICT, PLAN_NOT_APPROVED, PLAN_ACCOUNT_PENDING
     *                         or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $planId, CancellationInput $input): array
    {
        return $this->transactions->transactional(function () use ($actor, $planId, $input): array {
            $plan = $this->desk->get($planId);
            $this->authorizer->check($actor, new Permission(Permissions::PLANS_DELETE_ANY), $plan);
            $plan->assertVersion($input->version);
            $plan->assertUnderway();
            $paid = $this->accounts->paidCents($planId)
                ?? throw DomainException::conflict('PLAN_ACCOUNT_PENDING', 'As parcelas do plano ainda estão sendo geradas. Tente de novo em instantes.');

            $violations = new Violations;
            $reason = $violations->collect('reason', static fn (): PlanText => PlanText::requiredReason($input->reason));
            $refund = $this->refund($input, $paid, $violations);
            $violations->throwIfAny();

            /** @var PlanText $reason */
            /** @var PlanRefund $refund */
            $now = $this->clock->now();
            $plan->cancel($input->version, $reason, $refund, $actor->userId, $now);
            $this->plans->save($plan);

            $today = $this->clock->today()->format('Y-m-d');
            $number = (string) $plan->number();
            $this->events->publish(new TreatmentPlanCancelled(Uuid::generate($this->clock), $now, $plan->id(), $plan->patientId(), $number, $today, $actor->userId, $paid, $refund->refund->cents, $refund->retained->cents));

            if ($refund->refundedOn !== null && $refund->method !== null) {
                $this->events->publish(new PlanRefundRegistered(Uuid::generate($this->clock), $now, $plan->id(), $plan->patientId(), $number, $refund->refund->cents, $refund->refundedOn->format('Y-m-d'), $refund->method, $actor->userId));
            }

            $this->audit->record(new AuditEntry('treatment.plan_cancelled', 'treatment.plan', $plan->id(), $actor->userId, [
                'patient_id' => $plan->patientId()->value,
                'number' => $number,
                'reason' => $reason->value,
                'paid_cents' => $paid,
                'refund_cents' => $refund->refund->cents,
                'refunded_on' => $refund->refundedOn?->format('Y-m-d'),
                'refund_method' => $refund->method,
                'retained_cents' => $refund->retained->cents,
                'retention_reason' => $refund->retentionReason?->value,
            ]));

            return $this->desk->view($plan, $actor);
        });
    }

    /** The refund and the retention typed, null when a field is broken. */
    private function refund(CancellationInput $input, int $paid, Violations $violations): ?PlanRefund
    {
        $refund = $input->refundCents ?? 0;
        $retained = $input->retainedCents ?? 0;
        $broken = false;

        if ($refund + $retained !== $paid) {
            $violations->add(new Violation('CANCELLATION_TOTAL_MISMATCH', 'A devolução e a retenção precisam somar o total pago.', 'refund_cents'));
            $broken = true;
        }

        $day = null;
        $method = null;

        if ($refund > 0) {
            $day = $this->refundDay($input->refundedOn, $violations);
            $method = $this->refundMethod($input->refundMethod, $violations);
            $broken = $broken || $day === null || $method === null;
        }

        $reason = null;

        if ($retained > 0) {
            $reason = $violations->collect('retention_reason', static fn (): PlanText => PlanText::requiredReason($input->retentionReason));
            $broken = $broken || $reason === null;
        }

        return $broken ? null : new PlanRefund(new Money($refund), $day, $method, new Money($retained), $reason);
    }

    private function refundDay(?string $value, Violations $violations): ?DateTimeImmutable
    {
        if ($value === null) {
            $violations->add(new Violation('DATE_REQUIRED', 'Informe a data da devolução.', 'refunded_on'));

            return null;
        }

        $day = $this->desk->day($value, 'refunded_on', $violations);

        if ($day !== null && $day->format('Y-m-d') > $this->clock->today()->format('Y-m-d')) {
            $violations->add(new Violation('REFUND_DATE_IN_FUTURE', 'A data da devolução não pode ser futura.', 'refunded_on'));

            return null;
        }

        return $day;
    }

    private function refundMethod(?string $value, Violations $violations): ?string
    {
        if ($value === null) {
            $violations->add(new Violation('REFUND_METHOD_REQUIRED', 'Escolha a forma da devolução.', 'refund_method'));

            return null;
        }

        if (! in_array($value, InstallmentSchedules::PAYMENT_METHODS, true)) {
            $violations->add(new Violation('REFUND_METHOD_INVALID', 'Escolha uma forma de pagamento da lista.', 'refund_method'));

            return null;
        }

        return $value;
    }
}
