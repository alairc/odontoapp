<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Receivables\Contracts\PlanAccounts;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions;

/**
 * Shows, before confirming, the value and the installments before and after
 * an amendment (RN-PLA-033), by whoever may edit the plan: nothing changes.
 *
 * @phpstan-import-type AmendedInstallmentData from PlanAccounts
 *
 * @phpstan-type AmendmentPreviewData array{previous_total_cents: int, total_cents: int, paid_cents: int, installments_before: list<AmendedInstallmentData>, installments_after: list<AmendedInstallmentData>}
 */
#[RequiresPermission(Permissions::PLANS_EDIT_ANY)]
final readonly class PreviewAmendment
{
    public function __construct(
        private Authorizer $authorizer,
        private PlansDesk $desk,
        private PlanAmender $amender,
    ) {}

    /**
     * @return AmendmentPreviewData
     *
     * @throws DomainException PLAN_NOT_FOUND, FORBIDDEN, VERSION_CONFLICT, PLAN_NOT_APPROVED, PLAN_ACCOUNT_PENDING,
     *                         PLAN_ITEMS_LIMIT, DISCOUNT_EXCEEDS_SUBTOTAL or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $planId, AmendmentInput $input): array
    {
        $plan = $this->desk->get($planId);
        $this->authorizer->check($actor, new Permission(Permissions::PLANS_EDIT_ANY), $plan);
        $amended = $this->amender->amend($actor, $plan, $input);

        return [
            'previous_total_cents' => $amended['previous_total_cents'],
            'total_cents' => $amended['plan']->total()->cents,
            'paid_cents' => $amended['installments']['paid_cents'],
            'installments_before' => $amended['installments']['before'],
            'installments_after' => $amended['installments']['after'],
        ];
    }
}
