<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use OdontoApp\IdentityAccess\Interfaces\Http\Middleware\EnsureAccountAccess;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Infrastructure\Context\CorrelationId;
use OdontoApp\Shared\Interfaces\Http\Middleware\AssignCorrelationId;
use OdontoApp\Shared\Interfaces\Http\Middleware\ResolveTenant;
use OdontoApp\Shared\Interfaces\Http\ProblemDetails;

/** The API and every client asking for JSON get problem+json (ADR-0002 §3). */
$wantsProblemJson = static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // First of all: every response, errors included, carries the correlation ID.
        $middleware->prepend(AssignCorrelationId::class);

        // Sanctum SPA (ADR-0002 §1): requests from the application's origin get the
        // session cookie, CSRF check and AuthenticateSession (RN-IAM-018).
        $middleware->statefulApi();

        // The API never redirects a guest: it answers 401 problem+json.
        $middleware->redirectGuestsTo(static fn (): ?string => null);

        // The clinic comes from the authenticated user, after authentication (ADR-0004 §2).
        $middleware->appendToGroup('api', ResolveTenant::class);
        $middleware->appendToPriorityList(AuthenticatesRequests::class, ResolveTenant::class);

        // Then the situation of the account: 402 when delinquent, end of the session when suspended (ADR-0013 §5).
        $middleware->appendToGroup('api', EnsureAccountAccess::class);
        $middleware->appendToPriorityList(ResolveTenant::class, EnsureAccountAccess::class);
    })
    ->withExceptions(function (Exceptions $exceptions) use ($wantsProblemJson): void {
        $exceptions->shouldRenderJsonWhen($wantsProblemJson);

        // A refused operation is an answer, not a failure; only an unavailable dependency is reported.
        $exceptions->dontReportWhen(
            static fn (Throwable $error): bool => $error instanceof DomainException && $error->kind !== ErrorKind::Unavailable,
        );

        // S-01: rendering an error never touches the session or the authenticated user.
        $exceptions->render(static function (Throwable $error, Request $request) use ($wantsProblemJson) {
            if (! $wantsProblemJson($request) || $error instanceof HttpResponseException) {
                return null;
            }

            return ProblemDetails::fromThrowable($error)->toResponse(app(CorrelationId::class)->currentOrNew());
        });
    })->create();
