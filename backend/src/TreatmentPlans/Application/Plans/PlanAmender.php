<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Receivables\Contracts\PlanAccounts;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanItem;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;

/**
 * What the amendment and its preview share (RN-PLA-033), for a plan the use
 * case already checked the user may edit: the items are read and amended in memory, and
 * the new value goes through the financial module's rule for the
 * installments not paid (AMENDMENT_BELOW_PAID and the new installment).
 * Nothing is saved here.
 *
 * @phpstan-import-type AmendmentData from PlanAccounts
 */
final readonly class PlanAmender
{
    public function __construct(
        private PlansDesk $desk,
        private PlanAccounts $accounts,
        private Clock $clock,
    ) {}

    /**
     * @return array{plan: TreatmentPlan, previous_items: list<PlanItem>, previous_total_cents: int, installments: AmendmentData}
     *
     * @throws DomainException VERSION_CONFLICT, PLAN_NOT_APPROVED, PLAN_ACCOUNT_PENDING,
     *                         PLAN_ITEMS_LIMIT, DISCOUNT_EXCEEDS_SUBTOTAL or VALIDATION_FAILED with every broken field
     */
    public function amend(Actor $actor, TreatmentPlan $plan, AmendmentInput $input): array
    {
        $plan->assertVersion($input->version);
        $plan->assertUnderway();

        $previousItems = $plan->items();
        $previous = $plan->total()->cents;
        $plan->amend($input->version, $this->desk->amendedItems($input->items, $plan), $actor->userId, $this->clock->now());
        $installments = $this->accounts->amendment($plan->id(), $plan->total()->cents, $input->newInstallmentDueDate, $input->newInstallmentPaymentMethod)
            ?? throw DomainException::conflict('PLAN_ACCOUNT_PENDING', 'As parcelas do plano ainda estão sendo geradas. Tente de novo em instantes.');

        return ['plan' => $plan, 'previous_items' => $previousItems, 'previous_total_cents' => $previous, 'installments' => $installments];
    }
}
