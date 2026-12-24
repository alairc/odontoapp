<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Session;

use OdontoApp\Backoffice\Application\Login\SecondFactorAttempt;
use OdontoApp\Backoffice\Application\Port\BackofficeAudit;
use OdontoApp\Backoffice\Application\Port\BackofficeAuditEntry;
use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Application\Port\SecretCipher;
use OdontoApp\Backoffice\Domain\ValueObject\TotpSecret;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use SensitiveParameter;

/**
 * A new code of the authenticator with the session open, before a sensitive
 * action (RN-BKO-016). Only the authenticator: a recovery code is for getting
 * in, not for confirming. A wrong code counts for the lock (RN-BKO-006).
 */
#[NoPermissionRequired(reason: 'Confirms the second factor of the operator of the session (RN-BKO-016).')]
final readonly class ConfirmStepUp
{
    public function __construct(
        private LoggedInOperator $loggedIn,
        private SecondFactorAttempt $attempt,
        private OperatorRepository $operators,
        private SecretCipher $cipher,
        private BackofficeTransaction $transaction,
        private BackofficeAudit $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_SESSION_ENDED, OPERATOR_LOCKED or SECOND_FACTOR_INVALID
     */
    public function handle(#[SensitiveParameter] string $code, string $ip): void
    {
        $operator = $this->loggedIn->get();
        $now = $this->clock->now();
        $operator->assertNotLocked($now);

        /** @var string $encrypted a logged-in operator has an active authenticator */
        $encrypted = $operator->encryptedTotpSecret();
        $secret = TotpSecret::fromBytes($this->cipher->decrypt($encrypted));
        $this->attempt->run($operator, $ip, static fn () => $operator->verifyCode($secret, $code, $now));

        $this->transaction->run(function () use ($operator, $ip, $now): void {
            $this->operators->save($operator);
            $this->audit->record(new BackofficeAuditEntry('backoffice.step_up_confirmed', 'operator', $operator->id(), $ip, $now));
        });
    }
}
