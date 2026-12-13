<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Login;

use OdontoApp\Backoffice\Application\Port\BackofficeAudit;
use OdontoApp\Backoffice\Application\Port\BackofficeAuditEntry;
use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Backoffice\Application\Port\LoginAttemptLog;
use OdontoApp\Backoffice\Application\Port\LoginOutcome;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Application\Port\SecretCipher;
use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Backoffice\Domain\ValueObject\RecoveryCode;
use OdontoApp\Backoffice\Domain\ValueObject\TotpSecret;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use SensitiveParameter;

/**
 * Second step of the login: the code of the authenticator, or a recovery code
 * (RN-BKO-009, RN-BKO-012). A code already used is refused (RN-BKO-013); a
 * wrong one counts for the lock (CA-BKO-009). Only now is the operator logged
 * in, on a new session ID.
 */
#[NoPermissionRequired(reason: 'Step of the login in progress, after the right password (RN-BKO-009).')]
final readonly class CompleteOperatorLogin
{
    public function __construct(
        private PendingLogin $pending,
        private SecondFactorAttempt $attempt,
        private OperatorRepository $operators,
        private SecretCipher $cipher,
        private OperatorSession $session,
        private LoginAttemptLog $attempts,
        private BackofficeTransaction $transaction,
        private BackofficeAudit $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException LOGIN_EXPIRED, LOGIN_STEP_INVALID, OPERATOR_LOCKED or SECOND_FACTOR_INVALID
     */
    public function handle(#[SensitiveParameter] string $code, string $ip): void
    {
        $operator = $this->pending->at(OnboardingStep::EnterCode);
        $now = $this->clock->now();
        $byRecoveryCode = RecoveryCode::looksLikeOne($code);

        if ($byRecoveryCode) {
            $this->attempt->run($operator, $ip, static fn () => $operator->useRecoveryCode($code, $now));
        } else {
            /** @var string $encrypted an enrolled operator has a secret */
            $encrypted = $operator->encryptedTotpSecret();
            $secret = TotpSecret::fromBytes($this->cipher->decrypt($encrypted));
            $this->attempt->run($operator, $ip, static fn () => $operator->verifyCode($secret, $code, $now));
        }

        $this->transaction->run(function () use ($operator, $ip, $now, $byRecoveryCode): void {
            $this->operators->save($operator);
            $this->attempts->record($operator->email()->value, $operator->id(), $ip, LoginOutcome::Succeeded, $now);
            $this->audit->record(new BackofficeAuditEntry('backoffice.operator_logged_in', 'operator', $operator->id(), $ip, $now, metadata: [
                'method' => $byRecoveryCode ? 'recovery_code' : 'totp',
                'recovery_codes_left' => count($operator->recoveryCodeHashes()),
            ]));
        });

        $this->session->completeLogin($operator->id(), $now);
    }
}
