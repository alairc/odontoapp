<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Operators;

use OdontoApp\Backoffice\Application\Port\BackofficeAudit;
use OdontoApp\Backoffice\Application\Port\BackofficeAuditEntry;
use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Clears the authenticator and the recovery codes of an operator who lost
 * both; the next login registers a new one (RN-BKO-014). In the audit, with the
 * reason.
 */
#[NoPermissionRequired(reason: 'Command line only, on the server (RN-BKO-014).')]
final readonly class ResetOperatorSecondFactor
{
    public function __construct(
        private OperatorDirectory $directory,
        private OperatorRepository $operators,
        private BackofficeTransaction $transaction,
        private BackofficeAudit $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_NOT_FOUND or REASON_REQUIRED
     */
    public function handle(string $email, string $reason): void
    {
        $reason = AuditReason::required($reason);
        $operator = $this->directory->byEmail($email);
        $now = $this->clock->now();
        $operator->resetSecondFactor($now);

        $this->transaction->run(function () use ($operator, $now, $reason): void {
            $this->operators->save($operator);
            $this->audit->record(new BackofficeAuditEntry('backoffice.second_factor_reset', 'command', $operator->id(), null, $now, reason: $reason));
        });
    }
}
