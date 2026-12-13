<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Port;

/**
 * The audit of the backoffice (RN-BKO-010): append only, never edited nor
 * deleted (ADR-0016 §8).
 */
interface BackofficeAudit
{
    public function record(BackofficeAuditEntry $entry): void;
}
