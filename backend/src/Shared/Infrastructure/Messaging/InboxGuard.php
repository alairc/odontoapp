<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Messaging;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/**
 * Makes every consumer idempotent (ADR-0001 §5, rule 6). In one transaction it
 * records (consumer, event) in shared.inbox_processed and runs the handler:
 *
 * - first delivery: the record is new, the handler runs, both commit together;
 * - repeated delivery: the record exists, the handler is skipped;
 * - the handler throws: both roll back, and the next delivery tries again;
 * - two deliveries at once: the second insert waits for the first transaction
 *   on the primary key, then finds the record and skips.
 */
final readonly class InboxGuard
{
    public const string TABLE = 'shared.inbox_processed';

    public function __construct(
        private DatabaseManager $db,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private Clock $clock,
    ) {}

    /**
     * @param  callable(): void  $handler
     * @return bool true when the handler ran, false when the event was already processed
     */
    public function handle(string $consumer, IntegrationMessage $message, callable $handler): bool
    {
        return $this->transactions->transactional(function () use ($consumer, $message, $handler): bool {
            $recorded = $this->db->connection()->table(self::TABLE)->insertOrIgnore([
                'consumer' => $consumer,
                'event_id' => $message->eventId->value,
                'clinic_id' => $this->tenant->clinicId()->value,
                'processed_at' => Timestamp::of($this->clock->now()),
            ]);

            if ($recorded === 0) {
                return false;
            }

            $handler();

            return true;
        });
    }
}
