<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\LogIn;

use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Application\Port\AccountStatusReader;
use OdontoApp\IdentityAccess\Application\Port\CaptchaChallenges;
use OdontoApp\IdentityAccess\Application\Port\CredentialDirectory;
use OdontoApp\IdentityAccess\Application\Port\LoginThrottle;
use OdontoApp\IdentityAccess\Application\Port\PasswordHasher;
use OdontoApp\IdentityAccess\Application\Port\SessionAuthenticator;
use OdontoApp\IdentityAccess\Application\Port\StoredCredentials;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Email;

/**
 * Logs a user in by e-mail and password (RN-IAM-017, RN-IAM-005):
 *
 * 1. a locked e-mail + IP is refused before anything else (LoginThrottled);
 * 2. after a few failures the proof-of-work captcha is required (D-032);
 * 3. a wrong e-mail and a wrong password get the same answer, in the same time;
 * 4. only with the right password is the account situation checked, so a
 *    stranger never learns it (CA-IAM-006);
 * 5. the session starts on a new ID, and the login is audited in the clinic.
 */
#[NoPermissionRequired(reason: 'Public: this is how a user gets a session.')]
final readonly class LogIn
{
    public function __construct(
        private LoginThrottle $throttle,
        private CaptchaChallenges $captchas,
        private CredentialDirectory $credentials,
        private PasswordHasher $hasher,
        private AccountStatusReader $accounts,
        private ClinicDirectory $clinics,
        private SessionAuthenticator $session,
        private TenantContext $tenant,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws LoginThrottled when locked
     * @throws DomainException CAPTCHA_REQUIRED, CAPTCHA_INVALID, INVALID_CREDENTIALS or ACCOUNT_NOT_ACTIVE
     */
    public function handle(LogInCommand $command): void
    {
        $key = self::throttleKey($command->email, $command->ip);
        $attempts = $this->throttle->attempts($key);
        $now = $this->clock->now();

        if ($attempts->isLocked($now)) {
            throw new LoginThrottled($attempts->retryAfterSeconds($now));
        }

        if ($attempts->requiresCaptcha($now)) {
            $this->checkCaptcha($command);
        }

        $credentials = $this->findCredentials($command->email);

        if (! $this->hasher->verify($command->password, $credentials?->passwordHash) || $credentials === null) {
            $this->throttle->save($key, $attempts->withFailure($now));

            throw DomainException::businessRule('INVALID_CREDENTIALS', 'E-mail ou senha incorretos.');
        }

        $status = $this->accounts->statusOf($credentials->clinicId);

        if (! $status->allowsLogin()) {
            throw DomainException::notAllowed('ACCOUNT_NOT_ACTIVE', "Esta conta está {$status->label()}. Fale com o suporte do OdontoApp.");
        }

        $this->throttle->clear($key);

        $clinic = $this->clinics->find($credentials->clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $this->tenant->run(
            new Tenant($clinic->clinicId, $clinic->timeZone),
            fn () => $this->transactions->transactional(fn () => $this->audit->record(new AuditEntry(
                'identity.user_logged_in',
                'identity.user',
                $credentials->userId,
                $credentials->userId,
            ))),
        );

        $this->session->start($credentials->userId);
    }

    /**
     * Neither the e-mail nor the IP is kept in clear (LoginThrottle). The e-mail
     * is compared as typed, without case and outer spaces.
     */
    public static function throttleKey(string $email, string $ip): string
    {
        return hash('sha256', mb_strtolower(trim($email)).'|'.$ip);
    }

    private function checkCaptcha(LogInCommand $command): void
    {
        if ($command->captchaChallenge === null || $command->captchaSolution === null) {
            throw DomainException::businessRule('CAPTCHA_REQUIRED', 'Confirme que você não é um robô para continuar.', new Violation('CAPTCHA_REQUIRED', 'Resolva o desafio de segurança.', 'captcha'));
        }

        if (! $this->captchas->redeem($command->captchaChallenge, $command->captchaSolution)) {
            throw DomainException::businessRule('CAPTCHA_INVALID', 'O desafio de segurança expirou ou não foi resolvido. Tente de novo.', new Violation('CAPTCHA_INVALID', 'Desafio de segurança inválido.', 'captcha'));
        }
    }

    /** An e-mail that is not even valid is treated as an unknown one. */
    private function findCredentials(string $email): ?StoredCredentials
    {
        try {
            return $this->credentials->findByEmail(new Email($email));
        } catch (DomainException) {
            return null;
        }
    }
}
