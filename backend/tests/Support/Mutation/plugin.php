<?php

declare(strict_types=1);

/*
 * The plugin has no way to change the filter of a mutant. MutationTest::start() passes it
 * through an unqualified array_unique(), which PHP looks up in the namespace first: this
 * is the function it finds (T-334). Loaded by tests/Pest.php.
 */

namespace Pest\Mutate;

use Tests\Support\Mutation\MutantFilters;

/**
 * @param  array<array-key, string>  $filters
 * @return array<array-key, string>
 */
function array_unique(array $filters): array
{
    return MutantFilters::runnable($filters);
}
