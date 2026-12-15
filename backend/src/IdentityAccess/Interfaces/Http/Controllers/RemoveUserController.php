<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Application\RemoveUser\RemoveUser;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/users/{user}: removes (deactivates) a user, with users.delete (204, RN-IAM-036). */
final readonly class RemoveUserController
{
    public function __construct(
        private RemoveUser $removeUser,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $user): Response
    {
        $this->removeUser->handle($this->actor->get(), new Uuid($user));

        return new Response(status: 204);
    }
}
