<?php

declare(strict_types=1);

use Tests\Support\Database\TestDatabase;

test('D-089: each parallel process has its own test database', function (string|false $token, string $name): void {
    expect(TestDatabase::name($token))->toBe($name);
})->with([
    'sequential run' => [false, 'odonto_test'],
    'empty token' => ['', 'odonto_test'],
    'first process' => ['1', 'odonto_test_1'],
    'twelfth process' => ['12', 'odonto_test_12'],
]);

test('D-089: a token that is not a process number is refused', function (string $token): void {
    TestDatabase::name($token);
})->with(['0', '-1', '1x', "1\n", '100'])->throws(RuntimeException::class);

test('D-089: only a mutant of a parallel run skips the migrations', function (): void {
    expect(TestDatabase::isAlreadyMigrated('3', '/src/Money.php'))->toBeTrue()
        ->and(TestDatabase::isAlreadyMigrated('3', false))->toBeFalse()
        ->and(TestDatabase::isAlreadyMigrated(false, '/src/Money.php'))->toBeFalse()
        ->and(TestDatabase::isAlreadyMigrated(false, false))->toBeFalse();
});
