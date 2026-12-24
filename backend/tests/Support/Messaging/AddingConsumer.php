<?php

declare(strict_types=1);

namespace Tests\Support\Messaging;

use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Application\Messaging\IntegrationEventConsumer;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Infrastructure\Context\CorrelationId;

/**
 * A consumer that adds the event's amount to a counter: running it twice for the
 * same event would double the total, so only the InboxGuard keeps it right.
 * It also records the tenant and the correlation ID (of the context) it ran under.
 */
final class AddingConsumer implements IntegrationEventConsumer
{
    /** @var list<array{clinic: string, correlation: string|null}> */
    public static array $runs = [];

    public static bool $failNext = false;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly CorrelationId $correlation,
    ) {}

    public function handle(IntegrationMessage $message): void
    {
        $counter = (string) $message->payload['counter'];
        $amount = (int) $message->payload['amount'];

        DB::statement(
            'insert into testing.consumer_effects (counter, total) values (?, ?)
             on conflict (counter) do update set total = testing.consumer_effects.total + excluded.total',
            [$counter, $amount],
        );

        self::$runs[] = ['clinic' => $this->tenant->clinicId()->value, 'correlation' => $this->correlation->current()];

        if (self::$failNext) {
            self::$failNext = false;

            throw new \RuntimeException('Falha simulada do consumidor.');
        }
    }

    public static function reset(): void
    {
        self::$runs = [];
        self::$failNext = false;
    }

    public static function total(string $counter = 'default'): int
    {
        return (int) DB::scalar('select coalesce(sum(total), 0) from testing.consumer_effects where counter = ?', [$counter]);
    }
}
