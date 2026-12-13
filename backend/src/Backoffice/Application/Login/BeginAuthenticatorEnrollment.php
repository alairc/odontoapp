<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Login;

use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Application\Port\SecretCipher;
use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Backoffice\Domain\ValueObject\TotpSecret;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Gives the operator the secret of a new authenticator (RN-BKO-011), kept
 * encrypted (RN-BKO-015) until a code confirms it. Opening the screen again
 * shows the same secret, so a phone that already read it keeps working.
 */
#[NoPermissionRequired(reason: 'Step of the login in progress, after the right password (RN-BKO-011).')]
final readonly class BeginAuthenticatorEnrollment
{
    public function __construct(
        private PendingLogin $pending,
        private OperatorRepository $operators,
        private SecretCipher $cipher,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException LOGIN_EXPIRED or LOGIN_STEP_INVALID
     */
    public function handle(): AuthenticatorEnrollment
    {
        $operator = $this->pending->at(OnboardingStep::EnrollAuthenticator);
        $encrypted = $operator->encryptedTotpSecret();

        if ($encrypted !== null) {
            $secret = TotpSecret::fromBytes($this->cipher->decrypt($encrypted));
        } else {
            $secret = TotpSecret::fromBytes(random_bytes(TotpSecret::BYTES));
            $operator->beginEnrollment($this->cipher->encrypt($secret->bytes), $this->clock->now());
            $this->operators->save($operator);
        }

        return new AuthenticatorEnrollment($secret->base32(), $operator->email()->value);
    }
}
