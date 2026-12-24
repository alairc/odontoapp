<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Application\InspectInvitation\InspectInvitation;
use OdontoApp\IdentityAccess\Interfaces\Http\Requests\InvitationTokenRequest;
use OdontoApp\Shared\Interfaces\Http\Iso8601;

/** POST /api/v1/invitations/inspect: what the acceptance screen shows (RN-IAM-010). */
final readonly class InspectInvitationController
{
    public function __construct(private InspectInvitation $inspectInvitation) {}

    public function __invoke(InvitationTokenRequest $request): JsonResponse
    {
        $view = $this->inspectInvitation->handle($request->string('token')->toString());

        return new JsonResponse(['data' => [
            'name' => $view->name,
            'email' => $view->email,
            'kind' => $view->kind,
            'titular' => $view->titular,
            'clinic_name' => $view->clinicName,
            'expires_at' => Iso8601::utc($view->expiresAt),
        ]], 200, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE);
    }
}
