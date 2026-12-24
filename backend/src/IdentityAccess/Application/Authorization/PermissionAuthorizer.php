<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Authorization;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\GrantedPermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\IdentityAccess\Contracts\Authorization\ResourceRules;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Reason;

/**
 * ADR-0015 §2 and §4: the titular passes always (RN-IAM-014); anyone else needs
 * the grant, or a ResourceRule of the resource's module that lets them through.
 * Otherwise FORBIDDEN, naming the missing permission (RN-IAM-020).
 */
final readonly class PermissionAuthorizer implements Authorizer
{
    public function __construct(
        private PermissionCatalog $catalog,
        private RequestGrants $grants,
        private ResourceRules $rules,
    ) {}

    public function check(Actor $actor, Permission $permission, ?object $resource = null): void
    {
        $definition = $this->catalog->definition($permission);

        if ($actor->titular) {
            return;
        }

        $granted = $this->grants->of($actor->userId);

        if ($granted->has($permission) || ($resource !== null && $this->ruleAllows($actor, $permission, $resource, $granted))) {
            return;
        }

        throw self::forbidden($permission, $definition->description);
    }

    private static function forbidden(Permission $permission, string $description): DomainException
    {
        return DomainException::notAllowed(
            'FORBIDDEN',
            'Você não tem permissão para esta ação.',
            new Reason('MISSING_PERMISSION', "Falta a permissão “{$description}”.", ['missing_permission' => $permission->key]),
        );
    }

    private function ruleAllows(Actor $actor, Permission $permission, object $resource, GrantedPermissions $granted): bool
    {
        foreach ($this->rules->all() as $rule) {
            if ($rule->allows($actor, $permission, $resource, $granted)) {
                return true;
            }
        }

        return false;
    }
}
