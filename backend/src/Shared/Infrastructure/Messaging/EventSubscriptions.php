<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Messaging;

use InvalidArgumentException;
use OdontoApp\Shared\Application\Messaging\IntegrationEventConsumer;

/**
 * Which consumers react to each integration event. Each module's service
 * provider subscribes its consumers; the OutboxRelay reads this map.
 */
final class EventSubscriptions
{
    /** @var array<string, list<class-string<IntegrationEventConsumer>>> */
    private array $consumers = [];

    /**
     * @param  class-string  $consumer
     */
    public function subscribe(string $eventName, string $consumer): void
    {
        if (! is_subclass_of($consumer, IntegrationEventConsumer::class)) {
            throw new InvalidArgumentException("{$consumer} must implement ".IntegrationEventConsumer::class.'.');
        }

        if (! in_array($consumer, $this->consumers[$eventName] ?? [], true)) {
            $this->consumers[$eventName][] = $consumer;
        }
    }

    /**
     * @return list<class-string<IntegrationEventConsumer>>
     */
    public function consumersOf(string $eventName): array
    {
        return $this->consumers[$eventName] ?? [];
    }
}
