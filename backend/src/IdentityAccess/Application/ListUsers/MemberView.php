<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ListUsers;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** A user of the clinic as the users screen shows it. */
final readonly class MemberView
{
    public function __construct(
        public Uuid $userId,
        public string $name,
        public string $email,
        public string $kind,
        public bool $titular,
        public ?string $agendaColor,
        public ?string $croNumber,
        public ?string $croState,
        public DateTimeImmutable $joinedAt,
        public ?DateTimeImmutable $removedAt,
        public bool $mayRemove = false,
        public bool $mayReactivate = false,
    ) {}

    /** The same member, with what the viewer may do to them (T-132). */
    public function withPrerogatives(bool $mayRemove, bool $mayReactivate): self
    {
        return new self(
            $this->userId,
            $this->name,
            $this->email,
            $this->kind,
            $this->titular,
            $this->agendaColor,
            $this->croNumber,
            $this->croState,
            $this->joinedAt,
            $this->removedAt,
            $mayRemove,
            $mayReactivate,
        );
    }
}
