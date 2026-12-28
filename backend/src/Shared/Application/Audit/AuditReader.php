<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Audit;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Reads back the audit trail of the current clinic, for what a use case itself recorded. */
interface AuditReader
{
    /**
     * The metadata of the last entry of this action, by this actor and about
     * this record, since the instant given; null when there is none.
     *
     * @return array<string, scalar|null>|null
     */
    public function metadataOf(string $action, Uuid $subjectId, Uuid $actorId, DateTimeImmutable $since): ?array;

    /**
     * The last entries of this action by this actor since the instant given,
     * the newest first, one for each different metadata.
     *
     * @param  list<string>  $ignoring  names of the metadata that make no difference
     * @return list<array{occurred_at: DateTimeImmutable, metadata: array<string, scalar|null>}>
     */
    public function lastDifferent(string $action, Uuid $actorId, DateTimeImmutable $since, array $ignoring, int $limit): array;
}
