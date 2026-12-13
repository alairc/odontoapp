<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A person became a user of the clinic (RN-IAM-010). Carries what other modules
 * need to show the user: name, kind and, for a professional, the agenda colour
 * (Scheduling). No e-mail, no password data.
 */
final readonly class UserJoined implements IntegrationEvent
{
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $userId,
        public string $name,
        public string $kind,
        public bool $titular,
        public ?string $agendaColor,
    ) {}

    public static function name(): string
    {
        return 'identity.user_joined.v1';
    }

    public function eventId(): Uuid
    {
        return $this->eventId;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return [
            'user_id' => $this->userId->value,
            'name' => $this->name,
            'kind' => $this->kind,
            'titular' => $this->titular,
            'agenda_color' => $this->agendaColor,
        ];
    }
}
