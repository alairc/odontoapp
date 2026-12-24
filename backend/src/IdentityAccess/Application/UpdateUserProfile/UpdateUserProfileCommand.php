<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\UpdateUserProfile;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

final readonly class UpdateUserProfileCommand
{
    public function __construct(
        public Actor $actor,
        public Uuid $userId,
        public string $name,
        public ?string $agendaColor = null,
        public ?string $croNumber = null,
        public ?string $croState = null,
    ) {}
}
