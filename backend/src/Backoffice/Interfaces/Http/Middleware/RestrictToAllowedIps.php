<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Second check of the IP inside the panel, persistent across Livewire updates
 * (RN-BKO-002): a component of the backoffice called from another host still
 * answers 404 to an IP outside the list.
 */
final readonly class RestrictToAllowedIps
{
    public function __construct(private Config $config) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! self::isAllowed($this->config, $request)) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }

    /** Fails closed: an empty list or an unknown IP is refused (RN-BKO-003). */
    public static function isAllowed(Config $config, Request $request): bool
    {
        /** @var list<string> $allowed */
        $allowed = $config->get('backoffice.allowed_ips', []);
        $ip = $request->ip();

        return $allowed !== [] && $ip !== null && IpUtils::checkIp($ip, $allowed);
    }
}
