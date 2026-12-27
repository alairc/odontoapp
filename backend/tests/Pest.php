<?php

declare(strict_types=1);

use Pest\Mutate\Repositories\TelemetryRepository;
use Pest\Support\Container;
use Tests\Support\Mutation\SequentialDuration;
use Tests\TestCase;

/*
| Unit, Contract and Architecture run without the framework (ADR-0003).
| Integration, Feature and Concurrency boot Laravel against odonto_test.
*/
pest()->extend(TestCase::class)->in('Integration', 'Feature', 'Concurrency');

// Set only by tools/mutate.php (D-089).
if (($processes = (int) getenv('MUTATE_PROCESSES')) > 1) {
    Container::getInstance()->add(TelemetryRepository::class, new SequentialDuration($processes));
}
