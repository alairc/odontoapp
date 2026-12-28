<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

/** Where an item of an approved plan is (RN-PLA-014): pending, done (every unit) or cancelled. */
enum ItemStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Cancelled = 'cancelled';
}
