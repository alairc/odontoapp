<?php

declare(strict_types=1);

use Tests\Architecture\Support\Codebase;
use Tests\Architecture\Support\Rules;

/*
 * Rule 5 (ADR-0001 §7, ADR-0003 §4): time comes from the Clock, with the clinic's
 * time zone. Rule 4 and D-04: money is integer cents, never float.
 */

test('ADR-0001: Domain and Application never read the clock themselves (now(), date(), Carbon::now()...)', function (): void {
    expect(Rules::clockReads(Codebase::domainAndApplication()))->toBe([]);
});

test('D-04: no float in any Domain layer', function (): void {
    expect(Rules::floats(Codebase::domain()))->toBe([]);
});

test('ADR-0003: no test waits for real time (sleep, usleep): tests use FrozenClock', function (): void {
    expect(Rules::sleeps(Codebase::tests()))->toBe([]);
});
