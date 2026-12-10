<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Messaging;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/**
 * Moves committed outbox messages to the queue (ADR-0001 §5): one
 * DeliverIntegrationEvent per subscribed consumer, then marks the message as
 * published, all in one transaction.
 *
 * - It reads every clinic's messages, so it connects as odonto_system
 *   (BYPASSRLS) and is listed in config/system-jobs.php (ADR-0004 §4).
 * - FOR UPDATE SKIP LOCKED: relays running at the same time take different
 *   messages and never wait for each other.
 * - At least once: if the commit fails after dispatching, the message goes
 *   again; the InboxGuard makes the repeat harmless.
 */
final readonly class OutboxRelay
{
    public const string CONNECTION = 'pgsql_system';

    public function __construct(
        private DatabaseManager $db,
        private Dispatcher $bus,
        private EventSubscriptions $subscriptions,
        private Clock $clock,
    ) {}

    /**
     * @return int messages published in this batch
     */
    public function relay(int $batchSize): int
    {
        $connection = $this->db->connection(self::CONNECTION);

        return $connection->transaction(function () use ($connection, $batchSize): int {
            $messages = $connection->table(OutboxEventPublisher::TABLE)
                ->whereNull('published_at')
                ->orderBy('recorded_at')
                ->orderBy('event_id')
                ->limit($batchSize)
                ->lock('for update skip locked')
                ->get();

            if ($messages->isEmpty()) {
                return 0;
            }

            foreach ($messages as $message) {
                $this->dispatch($message);
            }

            $connection->table(OutboxEventPublisher::TABLE)
                ->whereIn('event_id', $messages->pluck('event_id')->all())
                ->update(['published_at' => Timestamp::of($this->clock->now())]);

            return $messages->count();
        });
    }

    private function dispatch(object $message): void
    {
        /** @var object{event_id: string, event_name: string, clinic_id: string, time_zone: string, occurred_at: string, payload: string, correlation_id: string|null} $message */
        /** @var array<string, mixed> $payload */
        $payload = json_decode($message->payload, true, flags: JSON_THROW_ON_ERROR);
        foreach ($this->subscriptions->consumersOf($message->event_name) as $consumer) {
            $this->bus->dispatch(new DeliverIntegrationEvent(
                $message->event_id,
                $message->event_name,
                $message->clinic_id,
                $message->time_zone,
                $message->occurred_at,
                $payload,
                // The job runs under the correlation ID of the request that published the event.
                $message->correlation_id,
                $consumer,
            ));
        }
    }
}
