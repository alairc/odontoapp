<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\AcceptInvitation;

use OdontoApp\IdentityAccess\Application\Invitation\InvitationIssuer;
use OdontoApp\IdentityAccess\Application\Invitation\InvitationLinks;
use OdontoApp\IdentityAccess\Application\InviteTitular\InviteTitular;
use OdontoApp\IdentityAccess\Application\Password\PasswordPolicy;
use OdontoApp\IdentityAccess\Application\Port\CredentialDirectory;
use OdontoApp\IdentityAccess\Application\Port\PasswordHasher;
use OdontoApp\IdentityAccess\Application\Port\PermissionStore;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\IdentityAccess\Contracts\Events\V1\UserJoined as UserJoinedV1;
use OdontoApp\IdentityAccess\Domain\Invitation;
use OdontoApp\IdentityAccess\Domain\InvitationRepository;
use OdontoApp\IdentityAccess\Domain\User;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The person of an invitation picks a password and becomes a user (RN-IAM-010,
 * RN-IAM-012). The link works once: the invitation is marked accepted in the same
 * transaction that creates the user, publishes identity.user_joined.v1 and audits.
 *
 * The token is the credential, so there is no login and no permission. The
 * session is not started here: the person logs in next, like everyone else.
 */
#[NoPermissionRequired(reason: 'The invitation token is the credential (RN-IAM-010).')]
final readonly class AcceptInvitation
{
    public function __construct(
        private InvitationLinks $links,
        private PasswordPolicy $passwords,
        private PasswordHasher $hasher,
        private CredentialDirectory $credentials,
        private UserRepository $users,
        private InvitationRepository $invitations,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private Clock $clock,
        private PermissionCatalog $catalog,
        private PermissionStore $permissions,
    ) {}

    /**
     * @return Uuid the new user's ID
     *
     * @throws DomainException INVITATION_NOT_FOUND, INVITATION_EXPIRED, INVITATION_ALREADY_USED,
     *                         VALIDATION_FAILED, EMAIL_IN_USE or TITULAR_ALREADY_EXISTS
     */
    public function handle(AcceptInvitationCommand $command): Uuid
    {
        return $this->links->open($command->token, function (Invitation $invitation) use ($command): Uuid {
            $invitation->assertUsable($this->clock->now());

            // Hashing is slow on purpose: done before the transaction opens.
            $password = $this->passwords->validate($command->password, $command->passwordConfirmation);
            $hash = $this->hasher->hash($password->value);

            return $this->transactions->transactional(function () use ($invitation, $hash): Uuid {
                if ($invitation->isForTitular() && $this->users->hasTitular()) {
                    throw InviteTitular::titularExists();
                }

                if ($this->credentials->emailInUse($invitation->email())) {
                    throw InvitationIssuer::emailInUse();
                }

                $now = $this->clock->now();
                $user = User::join(Uuid::generate($this->clock), $invitation, $hash, Uuid::generate($this->clock), $now);

                $this->users->add($user);
                $user->releaseEvents();

                // Every new user holds every key of the catalog (RN-IAM-021, D-004).
                $this->permissions->grant($user->id(), $this->catalog->keys(), null, $now);

                $invitation->accept($user->id(), $now);
                $this->invitations->save($invitation);

                $profile = $user->profile();
                $this->events->publish(new UserJoinedV1(
                    Uuid::generate($this->clock),
                    $now,
                    $user->id(),
                    $profile->name->value,
                    $profile->kind->value,
                    $user->isTitular(),
                    $profile->agendaColor?->value,
                ));

                $this->audit->record(new AuditEntry(
                    'identity.user_joined',
                    'identity.user',
                    $user->id(),
                    $user->id(),
                    ['kind' => $profile->kind->value, 'titular' => $user->isTitular(), 'invitation_id' => $invitation->id()->value],
                ));

                return $user->id();
            });
        });
    }
}
