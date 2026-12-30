<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use OdontoApp\IdentityAccess\Application\AccountAccess\CheckAccountAccess;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks the API of a suspended or delinquent account (ADR-0013 §5), after
 * ResolveTenant. A new route is born blocked: only the closed list below answers
 * a delinquent account (RN-ASS-062).
 *
 * A route without "auth" is public by its own means: login, logout, password
 * reset, invitation and the anamnesis link, which decides by itself (RN-ASS-064).
 */
final readonly class EnsureAccountAccess
{
    /** Who the user is, the situation of the account, the invoices and the fiscal notes. */
    public const array OPEN_WHEN_DELINQUENT = [
        'GET api/v1/me',
        'GET api/v1/me/permissions',
        'GET api/v1/subscription/status',
        'GET api/v1/subscription/invoices',
        'GET api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/link',
        'GET api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/content',
    ];

    public function __construct(private CheckAccountAccess $check) {}

    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws AuthenticationException when the session is over
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if ($route === null || $request->user() === null || ! in_array('auth', $route->gatherMiddleware(), true)) {
            return $next($request);
        }

        $method = $request->isMethod('HEAD') ? 'GET' : $request->method();

        if (! $this->check->handle(in_array("{$method} {$route->uri()}", self::OPEN_WHEN_DELINQUENT, true))) {
            throw new AuthenticationException;
        }

        return $next($request);
    }
}
