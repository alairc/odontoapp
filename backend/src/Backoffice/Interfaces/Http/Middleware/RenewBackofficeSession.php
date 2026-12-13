<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use OdontoApp\Backoffice\Application\Session\RenewOperatorSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * After the panel's authentication: 30 minutes without a request or 8 hours
 * since the login end the session (RN-BKO-007), and the operator goes back to
 * the login.
 */
final readonly class RenewBackofficeSession
{
    public function __construct(private RenewOperatorSession $renew) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->renew->handle($request->ip())) {
            return new RedirectResponse(Filament::getLoginUrl() ?? '/');
        }

        return $next($request);
    }
}
