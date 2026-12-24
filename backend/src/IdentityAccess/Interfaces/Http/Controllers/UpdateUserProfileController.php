<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Application\UpdateUserProfile\UpdateUserProfile;
use OdontoApp\IdentityAccess\Application\UpdateUserProfile\UpdateUserProfileCommand;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\IdentityAccess\Interfaces\Http\Requests\UpdateUserProfileRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/users/{user}/profile: name, agenda colour and CRO of a user, with users.edit (204, RN-IAM-016). */
final readonly class UpdateUserProfileController
{
    public function __construct(
        private UpdateUserProfile $updateUserProfile,
        private CurrentActor $actor,
    ) {}

    public function __invoke(UpdateUserProfileRequest $request, string $user): Response
    {
        $this->updateUserProfile->handle(new UpdateUserProfileCommand(
            $this->actor->get(),
            new Uuid($user),
            $request->string('name')->toString(),
            $request->filled('agenda_color') ? $request->string('agenda_color')->toString() : null,
            $request->filled('cro_number') ? $request->string('cro_number')->toString() : null,
            $request->filled('cro_state') ? $request->string('cro_state')->toString() : null,
        ));

        return new Response(status: 204);
    }
}
