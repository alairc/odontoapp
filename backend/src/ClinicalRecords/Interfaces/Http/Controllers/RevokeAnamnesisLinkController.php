<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\ClinicalRecords\Application\Anamnesis\RevokeAnamnesisLink;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/anamnesis-links/{link}/revoke: revokes a link not yet used (RN-PRO-016). */
final readonly class RevokeAnamnesisLinkController
{
    public function __construct(
        private RevokeAnamnesisLink $revokeLink,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $link): Response
    {
        $this->revokeLink->handle($this->actor->get(), new Uuid($link));

        return new Response(status: 204);
    }
}
