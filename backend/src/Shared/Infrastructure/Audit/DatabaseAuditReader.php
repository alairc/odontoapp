<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Audit;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Application\Audit\AuditReader;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/** Reads shared.audit_log under RLS: another clinic's entries are never found (ADR-0004). */
final readonly class DatabaseAuditReader implements AuditReader
{
    public function __construct(private DatabaseManager $db) {}

    public function metadataOf(string $action, Uuid $subjectId, Uuid $actorId, DateTimeImmutable $since): ?array
    {
        $metadata = $this->db->connection()->table(DatabaseAuditTrail::TABLE)
            ->where('action', $action)
            ->where('subject_id', $subjectId->value)
            ->where('actor_id', $actorId->value)
            ->where('occurred_at', '>=', Timestamp::of($since))
            ->orderByDesc('occurred_at')
            ->value('metadata');

        if (! is_string($metadata)) {
            return null;
        }

        /** @var array<string, scalar|null> $decoded */
        $decoded = json_decode($metadata, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
