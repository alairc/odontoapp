<?php

declare(strict_types=1);

use Pest\Mutate\MutationTest;
use Tests\Support\Mutation\MutantFilters;

/** @return list<string> */
function mutantFilters(int $count): array
{
    return array_map(
        static fn (int $i): string => 'Sample'.($i % 3).'Test::(.*)RN.GER.001.{1,2}a.rule.that.many.tests.cover.{1,2}case.'.$i,
        range(1, $count),
    );
}

test('T-334: a mutant covered by few tests runs only them', function (): void {
    $filters = mutantFilters(20);

    expect(MutantFilters::runnable([...$filters, $filters[0]]))->toBe($filters);
});

test('T-334: a mutant covered by too many tests runs their classes instead of no test', function (): void {
    $filters = mutantFilters(2000); // some 150 KB, over the limits of PCRE and of Linux

    $runnable = MutantFilters::runnable($filters);

    expect($runnable)->toBe(['Sample1Test::', 'Sample2Test::', 'Sample0Test::'])
        ->and(preg_match('"'.implode('|', $runnable).'"', 'P\Tests\Unit\Sample1Test::__pest_evaluable_anything'))->toBe(1);
});

test('T-334: the plugin still takes its filters from the function replaced here', function (): void {
    $source = (string) file_get_contents((string) (new ReflectionClass(MutationTest::class))->getFileName());

    expect($source)->toContain('$filters = array_unique($filters);')
        ->and($source)->not->toContain('use function array_unique')
        ->and($source)->toContain("'--filter=\"'.implode('|', \$filters).'\"'")
        ->and(function_exists('Pest\Mutate\array_unique'))->toBeTrue();
});
