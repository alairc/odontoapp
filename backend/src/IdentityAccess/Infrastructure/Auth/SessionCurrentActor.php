<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Auth;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\IdentityAccess\Domain\UserKind;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The Actor of the logged-in user, read from identity.users in the tenant of the
 * request, so a change of kind holds on the next request (RN-IAM-027). One read
 * per request: emptied at the start of each one (reset()).
 */
final class SessionCurrentActor implements CurrentActor
{
    private ?Actor $actor = null;

    public function __construct(
        private readonly AuthFactory $auth,
        private readonly UserRepository $users,
    ) {}

    public function reset(): void
    {
        $this->actor = null;
    }

    public function get(): Actor
    {
        if ($this->actor !== null) {
            return $this->actor;
        }

        $id = $this->auth->guard(LaravelSessionAuthenticator::GUARD)->id();

        if ($id === null) {
            throw new AuthenticationException;
        }

        $user = $this->users->get(new Uuid((string) $id));

        return $this->actor = new Actor($user->id(), $user->clinicId(), $user->profile()->kind === UserKind::Professional, $user->isTitular());
    }
}
