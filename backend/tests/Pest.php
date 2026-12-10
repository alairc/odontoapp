<?php

declare(strict_types=1);

use Tests\TestCase;

/*
| Unit, Contract and Architecture run without the framework (ADR-0003).
| Integration, Feature and Concurrency boot Laravel against odonto_test.
*/
pest()->extend(TestCase::class)->in('Integration', 'Feature', 'Concurrency');
