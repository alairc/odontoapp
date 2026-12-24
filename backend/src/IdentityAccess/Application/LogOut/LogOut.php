<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\LogOut;

use OdontoApp\IdentityAccess\Application\Port\SessionAuthenticator;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/** Ends the current session. Works without one, so it can always be called. */
#[NoPermissionRequired(reason: 'Ends the session of whoever calls it.')]
final readonly class LogOut
{
    public function __construct(private SessionAuthenticator $session) {}

    public function handle(): void
    {
        $this->session->end();
    }
}
