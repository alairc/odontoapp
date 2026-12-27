<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One unit of an item done (RN-PLA-014): when, by which Professional, and who
 * recorded it. Undoing keeps the record, with who undid it and when, so the
 * plan's history shows every change.
 */
final readonly class ItemExecution
{
    public function __construct(
        public Uuid $id,
        public Uuid $itemId,
        public DateTimeImmutable $performedOn,
        public Uuid $professionalId,
        public Uuid $recordedBy,
        public DateTimeImmutable $recordedAt,
        public ?Uuid $undoneBy = null,
        public ?DateTimeImmutable $undoneAt = null,
    ) {}

    public function isUndone(): bool
    {
        return $this->undoneAt !== null;
    }

    public function undone(Uuid $by, DateTimeImmutable $at): self
    {
        return new self($this->id, $this->itemId, $this->performedOn, $this->professionalId, $this->recordedBy, $this->recordedAt, $by, $at);
    }
}
