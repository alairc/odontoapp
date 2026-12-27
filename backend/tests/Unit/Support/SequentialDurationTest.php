<?php

declare(strict_types=1);

use Tests\Support\Mutation\SequentialDuration;

test('D-089: the time limit of a mutant counts the tests one after the other', function (): void {
    $telemetry = new SequentialDuration(8);
    $telemetry->initialTestSuiteDuration(7.5);

    expect($telemetry->getInitialTestSuiteDuration())->toBe(60.0);
});
