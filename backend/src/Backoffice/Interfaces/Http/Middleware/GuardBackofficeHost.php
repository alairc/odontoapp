<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Session\SessionManager;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Global, after TrustProxies and before the session starts, for every request to the backoffice host
 * (ADR-0016 §1 and §2), the Livewire updates included:
 *
 * 1. the IP must be in BACKOFFICE_ALLOWED_IPS, otherwise 404, as if the host did
 *    not exist; an empty list lets nobody in (RN-BKO-002, RN-BKO-003). The IP
 *    is the connection's, or the one a trusted proxy reports (RN-BKO-004);
 * 2. each host answers only its own routes, otherwise 404 (RN-BKO-001): the
 *    backoffice host, only the panel and Livewire; any other host, never
 *    Livewire nor the routes of Filament, which have no domain of their own and
 *    would otherwise reach the panel from outside the IP allowlist;
 * 3. the session uses a cookie of its own, "__Host-" when secure, strict, and
 *    30 minutes of inactivity (RN-BKO-001, RN-BKO-007): the cookie of the app
 *    is never read here, and the backoffice cookie never goes to the app;
 * 4. the default database connection is the backoffice one, odonto_backoffice,
 *    for the whole request (T-099), and the app's again at the end.
 */
final readonly class GuardBackofficeHost
{
    /** The connection of odonto_backoffice (config/database.php); the Interfaces never reach Persistence. */
    public const string CONNECTION = 'pgsql_backoffice';

    public function __construct(
        private Config $config,
        private Router $router,
        private SessionManager $sessions,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $domain = (string) $this->config->get('backoffice.domain');
        $route = $this->route($request);

        if (! self::isBackofficeHost($request, $domain)) {
            if ($route !== null && $this->isPanelOnly($route)) {
                throw new NotFoundHttpException;
            }

            return $next($request);
        }

        if (! RestrictToAllowedIps::isAllowed($this->config, $request)) {
            throw new NotFoundHttpException;
        }

        if ($route === null || ($route->getDomain() !== $domain && ! $this->isPanelOnly($route))) {
            throw new NotFoundHttpException;
        }

        $secure = (bool) $this->config->get('backoffice.secure_cookie', true);
        $name = (string) $this->config->get('backoffice.session_cookie');

        $session = [
            'session.cookie' => $secure ? "__Host-{$name}" : $name,
            'session.secure' => $secure,
            'session.domain' => null,
            'session.path' => '/',
            'session.same_site' => 'strict',
            'session.http_only' => true,
            'session.lifetime' => 30,
            'session.expire_on_close' => true,
            // The use cases of the modules run on the backoffice role here (T-099):
            // the grants of odonto_backoffice and tenant_isolation bound them.
            'database.default' => self::CONNECTION,
        ];
        $previous = [];
        foreach (array_keys($session) as $key) {
            $previous[$key] = $this->config->get($key);
        }
        // The store may exist already (a long-lived process, the tests): it
        // takes the name of the cookie it reads and writes from here.
        $store = $this->sessions->driver();
        $previousName = $store->getName();

        // Only for this request: the next one gets the session of the app again.
        $this->config->set($session);
        $store->setName($session['session.cookie']);

        try {
            return $next($request);
        } finally {
            $this->config->set($previous);
            $store->setName($previousName);
        }
    }

    /** The route the request will reach, or null when none (a 404 anyway). */
    private function route(Request $request): ?Route
    {
        try {
            return $this->router->getRoutes()->match($request);
        } catch (HttpException) {
            return null;
        }
    }

    /** Routes of Livewire and Filament without a domain: they serve only the panel. */
    private function isPanelOnly(Route $route): bool
    {
        $uri = $route->uri();
        $filament = (string) $this->config->get('filament.system_route_prefix', 'filament');

        return $route->getDomain() === null
            && (str_starts_with($uri, 'livewire') || $uri === $filament || str_starts_with($uri, $filament.'/'));
    }

    public static function isBackofficeHost(Request $request, string $domain): bool
    {
        return $domain !== '' && strcasecmp($request->getHost(), $domain) === 0;
    }
}
