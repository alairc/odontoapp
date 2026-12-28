<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\ValueObject;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * An item cancelled in an approved plan, by whom and when. Closing the
 * treatment cancels the pending items and keeps the plan's value
 * (RN-PLA-027); an amendment cancels an item and takes it out of the value
 * (RN-PLA-033).
 */
final readonly class ItemCancellation
{
    public function __construct(
        public Uuid $by,
        public DateTimeImmutable $at,
        public bool $keepsValue,
    ) {}
}
