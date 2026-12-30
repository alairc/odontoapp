<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Subscriptions\Application\RequestSignup\RequestSignup;
use OdontoApp\Subscriptions\Interfaces\Http\Requests\SignupRequest;

/** POST /api/v1/public/signups: a request, still without a confirmed e-mail (RN-ASS-020). */
final readonly class RequestSignupController
{
    public function __construct(private RequestSignup $requestSignup) {}

    public function __invoke(SignupRequest $request): JsonResponse
    {
        $signup = $this->requestSignup->handle($request->command());

        return new JsonResponse(['data' => [
            'signup_id' => $signup->signupId->value,
            'email' => $signup->email,
            'emailed' => $signup->emailed,
        ]], 201);
    }
}
