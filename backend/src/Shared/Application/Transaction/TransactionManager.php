<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Transaction;

/**
 * Runs a use case's work in one database transaction (ADR-0001 §6): the
 * aggregate, its outbox events and its audit entries commit or roll back
 * together (rule 6). A call inside another one joins it (savepoint).
 */
interface TransactionManager
{
    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function run(callable $work): mixed;

    /** True inside run(): the EventPublisher and the InboxGuard require it. */
    public function inTransaction(): bool;
}
