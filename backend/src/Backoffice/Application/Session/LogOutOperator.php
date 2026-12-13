<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Session;

use OdontoApp\Backoffice\Application\Port\BackofficeAudit;
use OdontoApp\Backoffice\Application\Port\BackofficeAuditEntry;
use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Ends the session of the operator, by choice or because it expired
 * (RN-BKO-007), with a line in the audit.
 */
#[NoPermissionRequired(reason: 'Ends only the session of the operator itself.')]
final readonly class LogOutOperator
{
    public function __construct(
        private OperatorSession $session,
        private BackofficeTransaction $transaction,
        private BackofficeAudit $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  'operator'|'idle'|'absolute'  $why
     */
    public function handle(?string $ip, string $why = 'operator'): void
    {
        $operatorId = $this->session->operator();
        $this->session->end();

        if ($operatorId !== null) {
            $now = $this->clock->now();
            $this->transaction->run(fn () => $this->audit->record(new BackofficeAuditEntry('backoffice.operator_logged_out', 'operator', $operatorId, $ip, $now, metadata: ['why' => $why])));
        }
    }
}
