<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\PasswordReset;

use OdontoApp\IdentityAccess\Application\Password\PasswordPolicy;
use OdontoApp\IdentityAccess\Application\Port\PasswordHasher;
use OdontoApp\IdentityAccess\Domain\PasswordReset;
use OdontoApp\IdentityAccess\Domain\PasswordResetRepository;
use OdontoApp\IdentityAccess\Domain\User;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use SensitiveParameter;

/**
 * Sets the new password of a reset link (RN-IAM-035, RN-IAM-012). The link
 * works once; the new hash ends every session of the user, since none of them
 * proved the new password (RN-IAM-018). The person logs in next.
 */
#[NoPermissionRequired(reason: 'The reset token is the credential (RN-IAM-035).')]
final readonly class ResetPassword
{
    public function __construct(
        private PasswordResetLinks $links,
        private PasswordPolicy $passwords,
        private PasswordHasher $hasher,
        private PasswordResetRepository $resets,
        private UserRepository $users,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException PASSWORD_RESET_NOT_FOUND, PASSWORD_RESET_INVALID, VALIDATION_FAILED or VERSION_CONFLICT
     */
    public function handle(#[SensitiveParameter] string $token, #[SensitiveParameter] string $password, #[SensitiveParameter] string $confirmation): void
    {
        $this->links->open($token, function (PasswordReset $reset, User $user) use ($password, $confirmation): void {
            $reset->assertUsable($this->clock->now());

            // Hashing is slow on purpose: done before the transaction opens.
            $hash = $this->hasher->hash($this->passwords->validate($password, $confirmation)->value);

            $this->transactions->transactional(function () use ($reset, $user, $hash): void {
                $now = $this->clock->now();
                $reset->use($now);
                $this->resets->save($reset);

                $user->changePassword($hash, $now);
                $this->users->save($user);

                $this->audit->record(new AuditEntry('identity.password_reset', 'identity.user', $user->id(), $user->id(), []));
            });
        });
    }
}
