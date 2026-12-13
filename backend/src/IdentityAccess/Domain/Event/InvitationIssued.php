<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain\Event;

use OdontoApp\Shared\Domain\Event\DomainEvent;

/** A single-use invitation link was issued (RN-IAM-010). */
final readonly class InvitationIssued extends DomainEvent {}
