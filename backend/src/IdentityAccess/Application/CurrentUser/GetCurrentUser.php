<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\CurrentUser;

use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The authenticated user's own data, read in the tenant of the request. */
#[NoPermissionRequired(reason: 'The user reads their own data.')]
final readonly class GetCurrentUser
{
    public function __construct(
        private UserRepository $users,
        private ClinicDirectory $clinics,
    ) {}

    /**
     * @throws DomainException USER_NOT_FOUND or CLINIC_NOT_FOUND
     */
    public function handle(Uuid $userId): CurrentUserView
    {
        $user = $this->users->get($userId);
        $clinic = $this->clinics->find($user->clinicId())
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');
        $profile = $user->profile();

        return new CurrentUserView(
            $user->id()->value,
            $profile->name->value,
            $user->email()->value,
            $profile->kind->value,
            $user->isTitular(),
            $profile->agendaColor?->value,
            $profile->cro?->number,
            $profile->cro?->state->value,
            $clinic->clinicId->value,
            $clinic->tradeName,
            $clinic->timeZone->getName(),
        );
    }
}
