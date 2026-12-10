<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use OdontoApp\Shared\Application\Transaction\TransactionManager;

/**
 * Transactions on the application connection (odonto_app, RLS applies).
 */
final readonly class DatabaseTransactionManager implements TransactionManager
{
    public function __construct(private ConnectionInterface $connection) {}

    public function run(callable $work): mixed
    {
        return $this->connection->transaction(static fn (): mixed => $work());
    }

    public function inTransaction(): bool
    {
        return $this->connection->transactionLevel() > 0;
    }
}
