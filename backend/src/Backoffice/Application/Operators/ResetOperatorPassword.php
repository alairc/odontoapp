<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Operators;

use OdontoApp\Backoffice\Application\Port\BackofficeAudit;
use OdontoApp\Backoffice\Application\Port\BackofficeAuditEntry;
use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Backoffice\Application\Port\OperatorPasswordHasher;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * A new provisional password, shown once; the operator changes it at the next
 * login (RN-BKO-008, RN-BKO-011).
 */
#[NoPermissionRequired(reason: 'Command line only, on the server (RN-BKO-008).')]
final readonly class ResetOperatorPassword
{
    public function __construct(
        private OperatorDirectory $directory,
        private OperatorRepository $operators,
        private OperatorPasswordHasher $hasher,
        private BackofficeTransaction $transaction,
        private BackofficeAudit $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_NOT_FOUND or REASON_REQUIRED
     */
    public function handle(string $email, string $reason): ProvisionalPassword
    {
        $reason = AuditReason::required($reason);
        $operator = $this->directory->byEmail($email);
        $provisional = ProvisionalPassword::generate();
        $now = $this->clock->now();
        $operator->resetPassword($this->hasher->hash($provisional->asPassword()->value), $now);

        $this->transaction->run(function () use ($operator, $now, $reason): void {
            $this->operators->save($operator);
            $this->audit->record(new BackofficeAuditEntry('backoffice.operator_password_reset', 'command', $operator->id(), null, $now, reason: $reason));
        });

        return $provisional;
    }
}
