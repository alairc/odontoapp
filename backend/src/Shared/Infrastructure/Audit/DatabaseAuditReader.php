<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Audit;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Application\Audit\AuditReader;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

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

        return is_string($metadata) ? self::decoded($metadata) : null;
    }

    public function lastDifferent(string $action, Uuid $actorId, DateTimeImmutable $since, array $ignoring, int $limit): array
    {
        $rows = $this->db->connection()->select(
            'SELECT * FROM (
                SELECT DISTINCT ON (k.compared) a.metadata, a.occurred_at, a.id
                FROM '.DatabaseAuditTrail::TABLE.' a
                CROSS JOIN LATERAL (SELECT a.metadata - CAST(? AS text[]) AS compared) k
                WHERE a.action = ? AND a.actor_id = ? AND a.occurred_at >= ?
                ORDER BY k.compared, a.occurred_at DESC, a.id DESC
            ) e ORDER BY e.occurred_at DESC, e.id DESC LIMIT ?',
            ['{'.implode(',', $ignoring).'}', $action, $actorId->value, Timestamp::of($since), $limit],
        );

        return array_values(array_map(static fn (stdClass $row): array => [
            'occurred_at' => new DateTimeImmutable((string) $row->occurred_at),
            'metadata' => self::decoded((string) $row->metadata),
        ], $rows));
    }

    /**
     * @return array<string, scalar|null>
     */
    private static function decoded(string $metadata): array
    {
        /** @var array<string, scalar|null> $decoded */
        $decoded = json_decode($metadata, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
