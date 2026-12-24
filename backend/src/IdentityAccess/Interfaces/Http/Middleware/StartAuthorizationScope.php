<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use OdontoApp\IdentityAccess\Infrastructure\Auth\AuthorizationScope;
use Symfony\Component\HttpFoundation\Response;

/**
 * Each API request reads the Actor and the grants anew (RN-IAM-027, S-09), even
 * in a process that serves more than one request (tests, Octane).
 */
final readonly class StartAuthorizationScope
{
    public function __construct(private AuthorizationScope $scope) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->scope->start();

        return $next($request);
    }
}
