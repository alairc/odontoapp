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
    ) {}
}
