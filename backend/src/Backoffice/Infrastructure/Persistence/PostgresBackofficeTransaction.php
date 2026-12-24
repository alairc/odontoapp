<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Infrastructure\Persistence;

use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;

final readonly class PostgresBackofficeTransaction implements BackofficeTransaction
{
    public function __construct(private BackofficeConnection $connection) {}

    public function run(callable $work): mixed
    {
        return $this->connection->get()->transaction(static fn (): mixed => $work());
    }
}
