<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Authorization;

use Attribute;

/**
 * The use case is an action of a backoffice operator (ADR-0016, T-099): it
 * receives the OperatorGate and asks it for the operator before doing anything.
 * With stepUp, the last second factor must be recent too (RN-BKO-016).
 *
 * The third form of declaration of ADR-0015, next to RequiresPermission and
 * NoPermissionRequired; the architecture suite accepts exactly one of the three.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class RequiresOperator
{
    public function __construct(public bool $stepUp = false) {}
}
