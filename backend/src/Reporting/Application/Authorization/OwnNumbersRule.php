<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Authorization;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\GrantedPermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Authorization\ResourceRule;
use OdontoApp\Reporting\Contracts\Permissions;

/**
 * A Professional sees the financial numbers of the plans they are responsible
 * for without reports.financial (RN-REL-003); a Collaborator sees none.
 */
final readonly class OwnNumbersRule implements ResourceRule
{
    public function allows(Actor $actor, Permission $permission, object $resource, GrantedPermissions $granted): bool
    {
        return $resource instanceof FinancialScope
            && $permission->key === Permissions::REPORTS_FINANCIAL
            && $actor->professional
            && $resource->responsibleId?->equals($actor->userId) === true;
    }
}
