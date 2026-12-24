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
 * Activates the authenticator with a valid code (RN-BKO-011) and logs the
 * operator in: the code is the second factor of this login. Returns the 10
 * recovery codes, shown once; only their hashes are kept (RN-BKO-012).
 */
#[NoPermissionRequired(reason: 'Step of the login in progress, after the right password (RN-BKO-011).')]
final readonly class ConfirmAuthenticatorEnrollment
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
     * @return list<string> the recovery codes, in clear, for this answer only
     *
     * @throws DomainException LOGIN_EXPIRED, LOGIN_STEP_INVALID or SECOND_FACTOR_INVALID
     */
    public function handle(#[SensitiveParameter] string $code, string $ip): array
    {
        $operator = $this->pending->at(OnboardingStep::EnrollAuthenticator);
        $encrypted = $operator->encryptedTotpSecret() ?? throw DomainException::notAllowed('LOGIN_EXPIRED', 'Sua entrada expirou. Digite o e-mail e a senha de novo.');
        $secret = TotpSecret::fromBytes($this->cipher->decrypt($encrypted));
        $now = $this->clock->now();

        $recoveryCodes = [];
        for ($i = 0; $i < RecoveryCode::COUNT; $i++) {
            $recoveryCodes[] = RecoveryCode::fromRandomBytes(random_bytes(10));
        }

        $this->attempt->run($operator, $ip, static fn () => $operator->confirmEnrollment($secret, $code, $recoveryCodes, $now));

        $this->transaction->run(function () use ($operator, $ip, $now): void {
            $this->operators->save($operator);
            $this->attempts->record($operator->email()->value, $operator->id(), $ip, LoginOutcome::Succeeded, $now);
            $this->audit->record(new BackofficeAuditEntry('backoffice.second_factor_enabled', 'operator', $operator->id(), $ip, $now));
            $this->audit->record(new BackofficeAuditEntry('backoffice.operator_logged_in', 'operator', $operator->id(), $ip, $now, metadata: ['method' => 'enrollment']));
        });

        $this->session->completeLogin($operator->id(), $now);

        return array_map(static fn (RecoveryCode $recovery): string => $recovery->value, $recoveryCodes);
    }
}
