<?php

declare(strict_types=1);

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;
use Laravel\Sanctum\Sanctum;

/*
| Sanctum in SPA mode only (ADR-0002 §1): the SPA and /api/v1 share the origin
| app.<domain>, and the session cookie authenticates. No API tokens: the
| personal_access_tokens table does not exist and the "sanctum" guard is not used.
|
| Requests whose Origin/Referer is one of the stateful domains get the session,
| CSRF check and AuthenticateSession (which ends a session whose password changed,
| RN-IAM-018).
*/

return [

    'stateful' => array_values(array_filter(explode(',', (string) env(
        'SANCTUM_STATEFUL_DOMAINS',
        Sanctum::currentApplicationUrlWithPort(),
    )))),

    'guard' => ['web'],

    'expiration' => null,

    'token_prefix' => '',

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],

];
