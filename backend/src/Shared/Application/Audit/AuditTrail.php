<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Audit;

/**
 * Append-only audit trail of the current clinic (ADR-0001 §6). The entry joins
 * the use case's transaction: if the operation rolls back, so does its record.
 * The clinic, the instant and the correlation ID are filled in by the trail.
 */
interface AuditTrail
{
    public function record(AuditEntry $entry): void;
}
