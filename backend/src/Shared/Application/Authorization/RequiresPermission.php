<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Authorization;

use Attribute;

/**
 * The use case checks this permission with the Authorizer (ADR-0015 §2,
 * RN-IAM-020). Every use case declares this or NoPermissionRequired; the
 * architecture suite fails otherwise, and the route suite proves the 403.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class RequiresPermission
{
    public function __construct(public string $permission) {}
}
