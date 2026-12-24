<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Port;

/**
 * A transaction on the backoffice connection (odonto_backoffice, ADR-0016 §7):
 * the operator, the login attempt and the audit commit together.
 */
interface BackofficeTransaction
{
    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function run(callable $work): mixed;
}
