<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Application\Transaction\TransactionManager;

/**
 * Transaction on the application connection. Repositories, the outbox and the
 * audit trail use the same connection, so they commit or roll back together.
 */
final readonly class DatabaseTransactionManager implements TransactionManager
{
    public function __construct(private DatabaseManager $db) {}

    public function transactional(callable $work): mixed
    {
        return $this->db->connection()->transaction(static fn (): mixed => $work());
    }
}
