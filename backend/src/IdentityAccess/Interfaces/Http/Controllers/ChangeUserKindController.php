<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Application\ChangeUserKind\ChangeUserKind;
use OdontoApp\IdentityAccess\Application\ChangeUserKind\ChangeUserKindCommand;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\IdentityAccess\Interfaces\Http\Requests\ChangeUserKindRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/users/{user}/kind: Professional ↔ Collaborator (204, RN-IAM-024). */
final readonly class ChangeUserKindController
{
    public function __construct(
        private ChangeUserKind $changeUserKind,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ChangeUserKindRequest $request, string $user): Response
    {
        $this->changeUserKind->handle(new ChangeUserKindCommand(
            $this->actor->get(),
            new Uuid($user),
            $request->string('kind')->toString(),
            $request->filled('agenda_color') ? $request->string('agenda_color')->toString() : null,
            $request->filled('cro_number') ? $request->string('cro_number')->toString() : null,
            $request->filled('cro_state') ? $request->string('cro_state')->toString() : null,
        ));

        return new Response(status: 204);
    }
}
