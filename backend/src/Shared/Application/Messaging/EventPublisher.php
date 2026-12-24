<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Messaging;

use OdontoApp\Shared\Domain\Event\IntegrationEvent;

/**
 * Publishes integration events through the transactional outbox (ADR-0001 §5,
 * rule 6). Called inside the TransactionManager, after the aggregate is saved:
 * the events are only delivered if that transaction commits.
 */
interface EventPublisher
{
    public function publish(IntegrationEvent ...$events): void;
}
