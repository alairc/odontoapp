<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Authorization;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\GrantedPermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Authorization\ResourceRule;
use OdontoApp\TreatmentPlans\Contracts\Permissions;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;

/**
 * The responsible of a plan edits it and discards or cancels it without
 * plans.edit_any or plans.delete_any, as long as they hold plans.view
 * (RN-IAM-025, RN-PLA-031, RN-PLA-040).
 */
final readonly class ResponsibleRule implements ResourceRule
{
    public function allows(Actor $actor, Permission $permission, object $resource, GrantedPermissions $granted): bool
    {
        return $resource instanceof TreatmentPlan
            && in_array($permission->key, [Permissions::PLANS_EDIT_ANY, Permissions::PLANS_DELETE_ANY], true)
            && $resource->isResponsible($actor->userId)
            && $granted->has(new Permission(Permissions::PLANS_VIEW));
    }
}
