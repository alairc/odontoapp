<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Messaging;

/**
 * Reaction of a module to another module's integration event (ADR-0001 §5).
 *
 * Delivery is at least once: the same message may arrive again. The InboxGuard
 * runs handle() once per consumer and event, in the same transaction as the
 * inbox record, inside the TenantContext of the event's clinic.
 */
interface IntegrationEventConsumer
{
    public function handle(IntegrationMessage $message): void;
}
