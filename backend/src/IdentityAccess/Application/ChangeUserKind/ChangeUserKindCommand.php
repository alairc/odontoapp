<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ChangeUserKind;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

final readonly class ChangeUserKindCommand
{
    public function __construct(
        public Actor $actor,
        public Uuid $userId,
        public string $kind,
        public ?string $agendaColor = null,
        public ?string $croNumber = null,
        public ?string $croState = null,
    ) {}
}
