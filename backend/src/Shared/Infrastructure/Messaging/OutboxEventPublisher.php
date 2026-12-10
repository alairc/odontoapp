<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Messaging;

use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;
use LogicException;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Infrastructure\Context\CorrelationId;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/**
 * Writes integration events to shared.outbox_messages on the application
 * connection, inside the transaction that saved the aggregate (rule 6). The
 * OutboxRelay delivers them after the commit; a rollback discards them.
 */
final readonly class OutboxEventPublisher implements EventPublisher
{
    public const string TABLE = 'shared.outbox_messages';

    /** "<module>.<event>.v<N>" (ADR-0001: incompatible change creates V2). */
    private const string NAME = '/^[a-z][a-z_]*\.[a-z][a-z0-9_]*\.v[1-9][0-9]*$/D';

    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
        private Clock $clock,
        private CorrelationId $correlation,
    ) {}

    public function publish(IntegrationEvent ...$events): void
    {
        if ($events === []) {
            return;
        }

        $connection = $this->db->connection();

        if ($connection->transactionLevel() === 0) {
            throw new LogicException('Integration events are published inside the transaction that saves the aggregate (rule 6).');
        }

        $tenant = $this->tenant->tenant();
        $recordedAt = Timestamp::of($this->clock->now());
        $correlationId = $this->correlation->current();

        $rows = [];
        foreach ($events as $event) {
            $name = $event::name();

            if (preg_match(self::NAME, $name) !== 1) {
                throw new InvalidArgumentException("Integration event name must look like 'module.event.v1', got '{$name}'.");
            }

            $rows[] = [
                'event_id' => $event->eventId()->value,
                'event_name' => $name,
                'clinic_id' => $tenant->clinicId->value,
                'time_zone' => $tenant->timeZone->getName(),
                'payload' => json_encode($event->payload(), JSON_THROW_ON_ERROR),
                'correlation_id' => $correlationId,
                'occurred_at' => Timestamp::of($event->occurredAt()),
                'recorded_at' => $recordedAt,
            ];
        }

        $connection->table(self::TABLE)->insert($rows);
    }
}
