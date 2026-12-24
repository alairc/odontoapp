<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Application\RemoveUser\ReactivateUser;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/users/{user}/reactivation: the titular brings a removed user back (204, RN-IAM-036). */
final readonly class ReactivateUserController
{
    public function __construct(
        private ReactivateUser $reactivateUser,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $user): Response
    {
        $this->reactivateUser->handle($this->actor->get(), new Uuid($user));

        return new Response(status: 204);
    }
}
