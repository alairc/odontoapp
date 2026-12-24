<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Infrastructure\Persistence;

use OdontoApp\Backoffice\Application\Port\BackofficeAudit;
use OdontoApp\Backoffice\Application\Port\BackofficeAuditEntry;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/** backoffice.audit_log: only INSERT, never edited nor deleted (RN-BKO-010). */
final readonly class PostgresBackofficeAudit implements BackofficeAudit
{
    public const string TABLE = 'backoffice.audit_log';

    public function __construct(
        private BackofficeConnection $connection,
        private Clock $clock,
    ) {}

    public function record(BackofficeAuditEntry $entry): void
    {
        $this->connection->get()->table(self::TABLE)->insert([
            'entry_id' => Uuid::generate($this->clock)->value,
            'action' => $entry->action,
            'actor' => $entry->actor,
            'operator_id' => $entry->operatorId?->value,
            'ip' => $entry->ip,
            'affected_clinic_id' => $entry->clinicId?->value,
            'reason' => $entry->reason,
            'metadata' => json_encode((object) $entry->metadata, JSON_THROW_ON_ERROR),
            'occurred_at' => Timestamp::of($entry->occurredAt),
        ]);
    }
}
