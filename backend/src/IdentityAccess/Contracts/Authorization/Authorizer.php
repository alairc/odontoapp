<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Authorization;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The single point of authorization (ADR-0015 §2), called inside the use case,
 * so the API, jobs and commands are checked alike (RN-IAM-020).
 */
interface Authorizer
{
    /**
     * @param  object|null  $resource  the loaded resource, for the ResourceRules of its module
     *
     * @throws DomainException FORBIDDEN (403), with the missing permission in reasons[]
     */
    public function check(Actor $actor, Permission $permission, ?object $resource = null): void;
}
