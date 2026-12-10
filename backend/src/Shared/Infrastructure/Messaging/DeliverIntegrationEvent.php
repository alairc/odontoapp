<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Messaging;

use DateTimeZone;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use LogicException;
use OdontoApp\Shared\Application\Messaging\IntegrationEventConsumer;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Context\CorrelationId;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/**
 * Delivers one outbox message to one consumer. The job runs for the clinic of
 * the event (ADR-0004: a job fills the TenantContext from the event), under the
 * correlation ID of the request that published it, through the InboxGuard.
 */
final class DeliverIntegrationEvent implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * @param  array<string, mixed>  $payload
     * @param  class-string<IntegrationEventConsumer>  $consumer
     */
    public function __construct(
        public readonly string $eventId,
        public readonly string $eventName,
        public readonly string $clinicId,
        public readonly string $timeZone,
        public readonly string $occurredAt,
        public readonly array $payload,
        public readonly ?string $correlationId,
        public readonly string $consumer,
    ) {}

    public function handle(Container $container, TenantContext $tenant, InboxGuard $inbox, CorrelationId $correlation): void
    {
        $correlation->use($this->correlationId);

        $message = new IntegrationMessage(
            new Uuid($this->eventId),
            $this->eventName,
            new Uuid($this->clinicId),
            Timestamp::parse($this->occurredAt),
            $this->payload,
            $this->correlationId,
        );

        $tenant->run(
            new Tenant($message->clinicId, new DateTimeZone($this->timeZone)),
            function () use ($container, $inbox, $message): void {
                $consumer = $container->make($this->consumer);

                if (! $consumer instanceof IntegrationEventConsumer) {
                    throw new LogicException("{$this->consumer} is not an integration event consumer.");
                }

                $inbox->handle($this->consumer, $message, static fn () => $consumer->handle($message));
            },
        );
    }
}
