<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions;

/**
 * One plan, with plans.view (RN-PLA-005).
 *
 * @phpstan-import-type PlanData from PlanView
 */
#[RequiresPermission(Permissions::PLANS_VIEW)]
final readonly class ShowPlan
{
    public function __construct(
        private Authorizer $authorizer,
        private PlansDesk $desk,
    ) {}

    /**
     * @return PlanData
     *
     * @throws DomainException FORBIDDEN or PLAN_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $planId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::PLANS_VIEW));

        return $this->desk->view($this->desk->get($planId), $actor);
    }
}
