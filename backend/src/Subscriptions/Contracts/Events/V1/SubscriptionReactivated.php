<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * No invoice blocks the account any more: the access is back (RN-ASS-065).
 * News, not the source of the access: who decides asks AccountAccess (ADR-0013 §3).
 */
final readonly class SubscriptionReactivated implements IntegrationEvent
{
    /** @param  DateTimeImmutable  $reactivatedOn  a day of the calendar of the clinic */
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $subscriptionId,
        public DateTimeImmutable $reactivatedOn,
    ) {}

    public static function name(): string
    {
        return 'subscriptions.subscription_reactivated.v1';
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
            'subscription_id' => $this->subscriptionId->value,
            'reactivated_on' => $this->reactivatedOn->format('Y-m-d'),
        ];
    }
}
