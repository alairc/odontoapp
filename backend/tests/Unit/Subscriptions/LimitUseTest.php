<?php

declare(strict_types=1);

use OdontoApp\Subscriptions\Domain\ValueObject\LimitUse;

/* The warning of the subscription screen (RN-ASS-012). */

mutates(LimitUse::class);

test('RN-ASS-012: warns only after 80% of the limit, and never without a limit', function (int $used, ?int $limit, bool $near): void {
    expect((new LimitUse($used, $limit))->nearLimit())->toBe($near);
})->with([
    'nothing used' => [0, 5, false],
    'exactly 80%' => [4, 5, false],
    'exactly 80% of many' => [800, 1000, false],
    'just above 80%' => [801, 1000, true],
    'full' => [5, 5, true],
    'above the limit' => [7, 5, true],
    'unlimited' => [9999, null, false],
]);
