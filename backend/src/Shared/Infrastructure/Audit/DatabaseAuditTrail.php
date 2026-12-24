<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Audit;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Context\CorrelationId;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/**
 * Writes to shared.audit_log on the application connection, so the entry joins
 * the use case's transaction. odonto_app may only insert and read there: the
 * trail cannot be edited or erased by the application (append-only).
 */
final readonly class DatabaseAuditTrail implements AuditTrail
{
    public const string TABLE = 'shared.audit_log';

    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
        private Clock $clock,
        private CorrelationId $correlation,
    ) {}

    public function record(AuditEntry $entry): void
    {
        $this->db->connection()->table(self::TABLE)->insert([
            'id' => Uuid::generate($this->clock)->value,
            'clinic_id' => $this->tenant->clinicId()->value,
            'actor_id' => $entry->actorId?->value,
            'action' => $entry->action,
            'subject_type' => $entry->subjectType,
            'subject_id' => $entry->subjectId?->value,
            'metadata' => json_encode((object) $entry->metadata, JSON_THROW_ON_ERROR),
            'correlation_id' => $this->correlation->current(),
            'occurred_at' => Timestamp::of($this->clock->now()),
        ]);
    }
}
