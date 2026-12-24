<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Authorization;

/**
 * A rule of the owner module about one resource (ADR-0015 §4): it may let the
 * Actor through without the permission, given the loaded resource and what the
 * Actor holds. Example: the plan's responsible edits it without plans.edit_any
 * if they have plans.view (RN-IAM-025, module TreatmentPlans).
 *
 * Returning false is "no opinion": the check goes on, and fails if nothing else
 * lets the Actor through. A rule never refuses what the catalog grants.
 */
interface ResourceRule
{
    public function allows(Actor $actor, Permission $permission, object $resource, GrantedPermissions $granted): bool;
}
