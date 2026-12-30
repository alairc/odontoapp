<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Backoffice\Application\Port\BackofficeAudit;
use OdontoApp\Backoffice\Application\Port\BackofficeAuditEntry;
use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The line of the backoffice audit after an action succeeded (RN-BKO-010, Q9):
 * the operator, the IP, the account and the reason. An action on a plan has no
 * account; the metadata says which plan (RN-BKO-019). The
 * module that owns the data keeps its own trail, inside the tenant.
 */
final readonly class AccountAudit
{
    public function __construct(
        private BackofficeTransaction $transaction,
        private BackofficeAudit $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  array<string, scalar|null>  $metadata
     */
    public function record(string $action, Uuid $operatorId, string $ip, ?Uuid $clinicId, ?string $reason = null, array $metadata = []): void
    {
        $entry = new BackofficeAuditEntry($action, 'operator', $operatorId, $ip, $this->clock->now(), $clinicId, $reason, $metadata);

        $this->transaction->run(fn () => $this->audit->record($entry));
    }
}
