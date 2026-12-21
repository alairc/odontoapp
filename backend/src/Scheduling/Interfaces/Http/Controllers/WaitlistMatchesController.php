<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OdontoApp\Scheduling\Application\Waitlist\MatchWaitlist;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/agendas/{professional}/waitlist-matches?date=&start=&end=: the requests that suit the time, without permission (RN-AGE-051). */
final readonly class WaitlistMatchesController
{
    public function __construct(private MatchWaitlist $matchWaitlist) {}

    public function __invoke(Request $request, string $professional): JsonResponse
    {
        $text = static fn (string $key): ?string => is_string($value = $request->input($key)) ? $value : null;

        return new JsonResponse(['data' => $this->matchWaitlist->handle(new Uuid($professional), $text('date'), $text('start'), $text('end'))]);
    }
}
