<?php

declare(strict_types=1);

namespace Tests\Support\Authorization;

use Illuminate\Http\JsonResponse;

/** Self-test of PermissionRouteProbe (ExampleGuardedRoutes). */
final readonly class ExampleCheckedController
{
    public function __construct(private ExampleCheckedUseCase $useCase) {}

    public function __invoke(): JsonResponse
    {
        $this->useCase->handle();

        return new JsonResponse(['ok' => true]);
    }
}
