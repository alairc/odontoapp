<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ResendSignupLink\ResendSignupLink;
use OdontoApp\Subscriptions\Interfaces\Http\Requests\ResendSignupLinkRequest;

/** POST /api/v1/public/signups/confirmation-email: another link to the same e-mail (RN-ASS-021). */
final readonly class ResendSignupLinkController
{
    public function __construct(private ResendSignupLink $resendLink) {}

    public function __invoke(ResendSignupLinkRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => ['emailed' => $this->resendLink->handle(new Uuid($request->string('signup_id')->toString()))]]);
    }
}
