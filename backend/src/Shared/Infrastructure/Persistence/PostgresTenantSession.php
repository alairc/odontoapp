<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Application\Tenancy\TenantSession;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Writes app.clinic_id on the application connection (odonto_app), which the
 * tenant_isolation policies read (ADR-0004 §3). Session level, not SET LOCAL:
 * reads outside a transaction are covered too.
 *
 * Clearing sets an empty string: once a custom setting exists in a session,
 * PostgreSQL returns '' (not NULL) after RESET, so the policies compare with
 * nullif(..., '') and an empty value matches no row (fail closed).
 */
final readonly class PostgresTenantSession implements TenantSession
{
    public function __construct(private DatabaseManager $db) {}

    public function bind(Uuid $clinicId): void
    {
        $this->db->connection()->selectOne("select set_config('app.clinic_id', ?, false)", [$clinicId->value]);
    }

    public function clear(): void
    {
        $this->db->connection()->selectOne("select set_config('app.clinic_id', '', false)");
    }
}
