<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Interfaces\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use OdontoApp\Shared\Application\Tenancy\ClinicMember;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Tenancy\TenantNotResolved;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fills the TenantContext from the authenticated user, and only from it: no
 * route parameter, query string, header or body chooses the clinic (ADR-0004 §2).
 * Runs after authentication (api group, priority list) and always leaves the
 * tenant at the end, so the connection keeps no app.clinic_id.
 *
 * A guest request goes on without a tenant: RLS shows it no account row.
 */
final readonly class ResolveTenant
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if (! $user instanceof ClinicMember) {
            throw new TenantNotResolved('The authenticated user does not belong to a clinic.');
        }

        return $this->tenant->run($user->tenant(), static fn (): Response => $next($request));
    }
}
