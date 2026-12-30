<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ConfirmSignup\ConfirmSignup;
use OdontoApp\Subscriptions\Interfaces\Http\Requests\ConfirmSignupRequest;

/**
 * POST /api/v1/public/signups/confirmation: the link of the e-mail
 * (RN-ASS-021). A POST of the page: opening the link, as some mail scanners do, confirms nothing.
 */
final readonly class ConfirmSignupController
{
    public function __construct(private ConfirmSignup $confirmSignup) {}

    public function __invoke(ConfirmSignupRequest $request): Response
    {
        $this->confirmSignup->handle(new Uuid($request->string('signup_id')->toString()), $request->string('token')->toString());

        return new Response(status: 204);
    }
}
