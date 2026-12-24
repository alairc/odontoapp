<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain\Event;

use OdontoApp\Shared\Domain\Event\DomainEvent;

/** A person accepted an invitation and became a user of the clinic (RN-IAM-010). */
final readonly class UserJoined extends DomainEvent {}
