<?php

declare(strict_types=1);

namespace Tests\Support\Mutation;

use Pest\Mutate\Repositories\TelemetryRepository;

/**
 * Time limit of a mutant in a parallel run (D-089). The plugin takes it from the first
 * run of the tests, which is N times shorter in parallel, while a mutant still runs its
 * tests one after the other. Without this, a mutant that survives many tests ends in
 * timeout, and a timeout counts as killed.
 */
final class SequentialDuration extends TelemetryRepository
{
    public function __construct(private readonly int $processes) {}

    public function initialTestSuiteDuration(float $duration): void
    {
        parent::initialTestSuiteDuration($duration * $this->processes);
    }
}
