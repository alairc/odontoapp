<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\PasswordReset;

use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Application\LogIn\LoginThrottled;
use OdontoApp\IdentityAccess\Application\Port\CredentialDirectory;
use OdontoApp\IdentityAccess\Application\Port\LoginThrottle;
use OdontoApp\IdentityAccess\Application\Port\PasswordResetLetter;
use OdontoApp\IdentityAccess\Application\Port\PasswordResetMailer;
use OdontoApp\IdentityAccess\Application\Port\StoredCredentials;
use OdontoApp\IdentityAccess\Domain\PasswordReset;
use OdontoApp\IdentityAccess\Domain\PasswordResetRepository;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordResetToken;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * "Esqueci minha senha" (RN-IAM-035, D-056): mails a link to set a new
 * password. The answer is the same whether the e-mail logs in or not, so nobody
 * learns who is a user. Requests are limited per e-mail + IP and per IP; a new
 * request replaces the open links of the user.
 */
#[NoPermissionRequired(reason: 'Public: the person is logged out and proves nothing but the e-mail (RN-IAM-035).')]
final readonly class RequestPasswordReset
{
    private const string KEY_PREFIX = 'password-reset|';

    public function __construct(
        private CredentialDirectory $credentials,
        private LoginThrottle $throttle,
        private ClinicDirectory $clinics,
        private UserRepository $users,
        private PasswordResetRepository $resets,
        private PasswordResetMailer $mailer,
        private TenantContext $tenant,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws LoginThrottled when the e-mail + IP or the IP asked too often
     */
    public function handle(string $email, string $ip): void
    {
        $now = $this->clock->now();
        $keys = [
            hash('sha256', self::KEY_PREFIX.mb_strtolower(trim($email)).'|'.$ip),
            hash('sha256', self::KEY_PREFIX.$ip),
        ];

        foreach ($keys as $key) {
            $attempts = $this->throttle->attempts($key);

            if ($attempts->isLocked($now)) {
                throw new LoginThrottled($attempts->retryAfterSeconds($now));
            }
        }

        foreach ($keys as $key) {
            $this->throttle->save($key, $this->throttle->attempts($key)->withFailure($now));
        }

        $credentials = $this->find($email);
        $clinic = $credentials === null ? null : $this->clinics->find($credentials->clinicId);

        if ($credentials === null || $clinic === null) {
            return;
        }

        $letter = $this->tenant->run(
            new Tenant($clinic->clinicId, $clinic->timeZone),
            fn (): PasswordResetLetter => $this->transactions->transactional(function () use ($credentials, $clinic): PasswordResetLetter {
                $now = $this->clock->now();
                $user = $this->users->get($credentials->userId);

                foreach ($this->resets->openFor($user->id()) as $open) {
                    $open->revoke($now);
                    $this->resets->save($open);
                }

                $token = PasswordResetToken::generate();
                $reset = PasswordReset::issue(Uuid::generate($this->clock), $clinic->clinicId, $user->id(), $token->hash(), $now);
                $this->resets->add($reset);

                $this->audit->record(new AuditEntry('identity.password_reset_requested', 'identity.user', $user->id(), $user->id(), []));

                return new PasswordResetLetter($user->email()->value, $user->profile()->name->value, $clinic->tradeName, $token->value, $reset->expiresAt());
            }),
        );

        $this->mailer->send($letter);
    }

    private function find(string $email): ?StoredCredentials
    {
        try {
            return $this->credentials->findByEmail(new Email($email));
        } catch (DomainException) {
            return null;
        }
    }
}
