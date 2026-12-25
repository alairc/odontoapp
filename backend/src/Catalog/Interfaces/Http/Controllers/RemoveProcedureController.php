<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\Catalog\Application\Procedures\RemoveProcedure;
use OdontoApp\Catalog\Interfaces\Http\Requests\VersionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/procedures/{procedure}: removes a procedure logically (RN-CAT-016). */
final readonly class RemoveProcedureController
{
    public function __construct(
        private RemoveProcedure $removeProcedure,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $request, string $procedure): Response
    {
        $this->removeProcedure->handle($this->actor->get(), new Uuid($procedure), $request->version());

        return new Response(status: 204);
    }
}
