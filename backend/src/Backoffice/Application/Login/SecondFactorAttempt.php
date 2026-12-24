<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Login;

use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Backoffice\Application\Port\LoginAttemptLog;
use OdontoApp\Backoffice\Application\Port\LoginOutcome;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Runs a check of the second factor on the operator. A wrong code is a failure
 * that must stay recorded even though the check throws (RN-BKO-013): the
 * operator is saved and the attempt logged before the error goes up. When the
 * failure locks the operator, the login in progress ends.
 */
final readonly class SecondFactorAttempt
{
    public function __construct(
        private OperatorRepository $operators,
        private LoginAttemptLog $attempts,
        private OperatorSession $session,
        private BackofficeTransaction $transaction,
        private Clock $clock,
    ) {}

    /**
     * @param  callable(): void  $check  the domain call that verifies the code
     *
     * @throws DomainException SECOND_FACTOR_INVALID
     */
    public function run(Operator $operator, string $ip, callable $check): void
    {
        try {
            $check();
        } catch (DomainException $error) {
            if ($error->errorCode !== 'SECOND_FACTOR_INVALID') {
                throw $error;
            }

            $now = $this->clock->now();
            $this->transaction->run(function () use ($operator, $ip, $now): void {
                $this->operators->save($operator);
                $this->attempts->record($operator->email()->value, $operator->id(), $ip, LoginOutcome::CodeInvalid, $now);
            });

            if ($operator->isLocked($now)) {
                $this->session->end();
            }

            throw $error;
        }
    }
}
