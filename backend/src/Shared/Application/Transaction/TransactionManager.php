<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Transaction;

/**
 * Unit of work of a use case (ADR-0001 §6): the aggregate, its outbox events and
 * its audit entry are committed together, or none of them is.
 */
interface TransactionManager
{
    /**
     * Runs the work in one transaction: commits when it returns, rolls back and
     * rethrows when it throws. Nested calls join the outer transaction.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function transactional(callable $work): mixed;
}
