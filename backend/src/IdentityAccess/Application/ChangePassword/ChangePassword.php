<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ChangePassword;

use OdontoApp\IdentityAccess\Application\Password\PasswordPolicy;
use OdontoApp\IdentityAccess\Application\Port\PasswordHasher;
use OdontoApp\IdentityAccess\Application\Port\SessionAuthenticator;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\IdentityAccess\Domain\ValueObject\Password;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * The user changes their own password (RN-IAM-012, RN-IAM-018): the current one
 * is confirmed, the new one follows the policy, and every other session of the
 * user ends; the current one goes on.
 */
#[NoPermissionRequired(reason: 'The user changes their own password, confirming the current one.')]
final readonly class ChangePassword
{
    public function __construct(
        private UserRepository $users,
        private PasswordPolicy $passwords,
        private PasswordHasher $hasher,
        private SessionAuthenticator $session,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException VALIDATION_FAILED with every broken field (CURRENT_PASSWORD_INVALID among them)
     */
    public function handle(ChangePasswordCommand $command): void
    {
        $user = $this->users->get($command->userId);
        $violations = new Violations;

        if (! $this->hasher->verify($command->currentPassword, $user->passwordHash())) {
            $violations->add(new Violation('CURRENT_PASSWORD_INVALID', 'A senha atual não confere.', 'current_password'));
        }

        $password = $violations->collectAll(fn (): Password => $this->passwords->validate($command->password, $command->passwordConfirmation));
        $violations->throwIfAny();

        /** @var Password $password */
        $hash = $this->hasher->hash($password->value);

        $this->transactions->transactional(function () use ($user, $hash): void {
            $user->changePassword($hash, $this->clock->now());
            $this->users->save($user);

            $this->audit->record(new AuditEntry('identity.password_changed', 'identity.user', $user->id(), $user->id()));
        });

        $this->session->refresh($user->id());
    }
}
