<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The account was blocked: an invoice passed the 10 days of grace (RN-ASS-061).
 * News, not the source of the access: who decides asks AccountAccess (ADR-0013 §3).
 */
final readonly class SubscriptionBecameDelinquent implements IntegrationEvent
{
    /** @param  DateTimeImmutable  $delinquentSince  a day of the calendar of the clinic */
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $subscriptionId,
        public DateTimeImmutable $delinquentSince,
    ) {}

    public static function name(): string
    {
        return 'subscriptions.subscription_became_delinquent.v1';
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
            'delinquent_since' => $this->delinquentSince->format('Y-m-d'),
        ];
    }
}
