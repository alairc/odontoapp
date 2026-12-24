<?php

declare(strict_types=1);

namespace Tests\Support\Backoffice;

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/** The backoffice host as the HTTP tests reach it (phpunit.xml). */
final class BackofficeHttp
{
    public const string URL = 'http://backoffice.localhost';

    /** The session cookie of the backoffice, secure in the tests. */
    public const string COOKIE = '__Host-odonto_backoffice';

    /** A path, or the path of a named route (as "livewire.update"). */
    public static function path(string $pathOrRoute): string
    {
        if (str_starts_with($pathOrRoute, '/')) {
            return $pathOrRoute;
        }

        $update = (string) parse_url(route('default-livewire.update'), PHP_URL_PATH);

        return match ($pathOrRoute) {
            'livewire.update' => $update,
            // The script of Livewire has no route name; it sits next to the update.
            'livewire.script' => dirname($update).'/livewire.js',
            default => (string) parse_url(route($pathOrRoute), PHP_URL_PATH),
        };
    }

    /** @param TestResponse<Response> $response */
    public static function cookie(TestResponse $response, string $name): ?Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name) {
                return $cookie;
            }
        }

        return null;
    }

    /**
     * Ends the "request" that ran outside HTTP (the use cases, Livewire::test)
     * and returns its session ID, for the next HTTP request to send as the
     * cookie of the same browser.
     */
    public static function handOverSession(): string
    {
        $store = app('session')->driver();
        $store->save();
        $id = $store->getId();
        // The Store object outlives a test request; only the handler should remember sessions.
        $store->flush();
        app('auth')->forgetGuards();

        return $id;
    }
}
