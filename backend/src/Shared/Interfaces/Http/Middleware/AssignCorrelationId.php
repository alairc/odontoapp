<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Interfaces\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use OdontoApp\Shared\Infrastructure\Context\CorrelationId;
use Symfony\Component\HttpFoundation\Response;

/**
 * First global middleware (ADR-0002 §2): adopts the client's X-Correlation-Id
 * when it is a UUID, otherwise creates one, and returns it on every response,
 * errors included. Logs and the jobs dispatched by the request carry it.
 */
final readonly class AssignCorrelationId
{
    public function __construct(private CorrelationId $correlation) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $this->correlation->use($request->headers->get(CorrelationId::HEADER));

        $response = $next($request);
        $response->headers->set(CorrelationId::HEADER, $id);

        return $response;
    }
}
