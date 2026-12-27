<?php

declare(strict_types=1);

/*
| tools/mutate-classes.php picks what `make mutate-changed` mutates (D-089). It runs here
| on this repository, over real classes: Cnpj is declared in mutates() by DocumentsTest.
*/

function classesToMutate(string ...$changed): string
{
    $process = proc_open(
        [PHP_BINARY, dirname(__DIR__, 3).'/tools/mutate-classes.php'],
        [['pipe', 'r'], ['pipe', 'w'], STDERR],
        $pipes,
    );
    fwrite($pipes[0], implode("\n", $changed));
    fclose($pipes[0]);
    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);

    expect(proc_close($process))->toBe(0);

    return $output;
}

test('D-089: a changed class declared in mutates() is mutated', function (): void {
    expect(classesToMutate('src/Shared/Domain/ValueObject/Cnpj.php'))
        ->toBe('OdontoApp\Shared\Domain\ValueObject\Cnpj');
});

test('D-089: a changed test brings the classes it declares', function (): void {
    expect(explode(',', classesToMutate('tests/Unit/Shared/ValueObject/DocumentsTest.php')))->toBe([
        'OdontoApp\Shared\Domain\ValueObject\Cep',
        'OdontoApp\Shared\Domain\ValueObject\Cnpj',
        'OdontoApp\Shared\Domain\ValueObject\Cpf',
    ]);
});

test('D-089: removed files, tools and undeclared classes are left out', function (): void {
    expect(classesToMutate('src/Shared/Removed.php', 'tools/coverage-gate.php', 'app/Providers/AppServiceProvider.php', 'composer.lock'))
        ->toBe('')
        ->and(classesToMutate())->toBe('');
});
