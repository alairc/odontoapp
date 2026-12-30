<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\PlanChange;

/** Where a request to change plans is (RN-ASS-070): only an open one can be decided or replaced. */
enum PlanChangeStatus: string
{
    case Open = 'open';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
    /** The titular asked for another plan before the decision. */
    case Replaced = 'replaced';
}
