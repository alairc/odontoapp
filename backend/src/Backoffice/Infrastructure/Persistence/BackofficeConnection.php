<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Infrastructure\Persistence;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;

/**
 * The connection of the backoffice, with the odonto_backoffice role (ADR-0016
 * §7, ADR-0004 §4): privileges only on the backoffice schema and, later, on
 * the count views; never on schemas with patient data.
 */
final readonly class BackofficeConnection
{
    public const string NAME = 'pgsql_backoffice';

    public function __construct(private DatabaseManager $db) {}

    public function get(): Connection
    {
        return $this->db->connection(self::NAME);
    }
}
