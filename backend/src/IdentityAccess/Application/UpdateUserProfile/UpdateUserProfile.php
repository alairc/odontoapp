<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\UpdateUserProfile;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Permissions;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\IdentityAccess\Domain\ValueObject\MemberProfile;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Edits the data of a user of the clinic: name and, for a Professional, agenda
 * colour and CRO (RN-IAM-016), with users.edit. The kind changes in its own
 * use case (RN-IAM-024) and the e-mail does not change (RN-IAM-031).
 */
#[RequiresPermission(Permissions::USERS_EDIT)]
final readonly class UpdateUserProfile
{
    public function __construct(
        private Authorizer $authorizer,
        private UserRepository $users,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, USER_NOT_FOUND, VALIDATION_FAILED or VERSION_CONFLICT
     */
    public function handle(UpdateUserProfileCommand $command): void
    {
        $this->authorizer->check($command->actor, Permissions::of(Permissions::USERS_EDIT));

        $target = $this->users->get($command->userId);
        $profile = MemberProfile::fromInput($command->name, $target->profile()->kind->value, $command->agendaColor, $command->croNumber, $command->croState);

        $this->transactions->transactional(function () use ($command, $target, $profile): void {
            $target->changeProfile($profile, $this->clock->now());
            $this->users->save($target);

            $this->audit->record(new AuditEntry('identity.user_profile_updated', 'identity.user', $target->id(), $command->actor->userId, []));
        });
    }
}
