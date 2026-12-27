<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\Catalog\Application\Groups\RemoveProcedureGroup;
use OdontoApp\Catalog\Interfaces\Http\Requests\VersionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/procedure-groups/{group}: removes an empty procedure group (RN-CAT-017). */
final readonly class RemoveProcedureGroupController
{
    public function __construct(
        private RemoveProcedureGroup $removeGroup,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $request, string $group): Response
    {
        $this->removeGroup->handle($this->actor->get(), new Uuid($group), $request->version());

        return new Response(status: 204);
    }
}
