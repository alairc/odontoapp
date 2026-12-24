<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Application\LogOut\LogOut;

/** POST /api/v1/auth/logout: ends the session (204), with or without one. */
final readonly class LogoutController
{
    public function __construct(private LogOut $logOut) {}

    public function __invoke(): Response
    {
        $this->logOut->handle();

        return new Response(status: 204);
    }
}
