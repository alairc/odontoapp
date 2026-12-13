<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Application\Password\PasswordPolicy;
use OdontoApp\IdentityAccess\Domain\ValueObject\Password;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordHash;
use OdontoApp\IdentityAccess\Infrastructure\Security\FileCommonPasswords;
use Tests\Support\IdentityAccess\Violated;

mutates(Password::class, PasswordHash::class, PasswordPolicy::class, FileCommonPasswords::class);

test('RN-IAM-012: a password has at least 8 characters, counted as characters, not bytes', function (): void {
    expect(Password::fromInput('12345a7b', '12345a7b')->value)->toBe('12345a7b')
        ->and(Password::fromInput('çãéíõúâê', 'çãéíõúâê')->value)->toBe('çãéíõúâê')
        ->and(Violated::fields(fn () => Password::fromInput('1234567', '1234567')))->toBe([['PASSWORD_TOO_SHORT', 'password']])
        ->and(Violated::fields(fn () => Password::fromInput('çãéíõúâ', 'çãéíõúâ')))->toBe([['PASSWORD_TOO_SHORT', 'password']]);
});

test('RN-IAM-012: a password has at most 128 characters', function (): void {
    $max = str_repeat('a', 128);
    $over = str_repeat('a', 129);

    expect(Password::fromInput($max, $max)->value)->toBe($max)
        ->and(Violated::fields(fn () => Password::fromInput($over, $over)))->toBe([['PASSWORD_TOO_LONG', 'password']]);
});

test('RN-IAM-012: the password is confirmed, and every broken rule comes at once', function (): void {
    expect(Violated::fields(fn () => Password::fromInput('Sorriso#2026', 'Sorriso#2027')))
        ->toBe([['PASSWORD_CONFIRMATION_MISMATCH', 'password_confirmation']])
        ->and(Violated::fields(fn () => Password::fromInput('curta', 'outra')))
        ->toBe([['PASSWORD_TOO_SHORT', 'password'], ['PASSWORD_CONFIRMATION_MISMATCH', 'password_confirmation']]);
});

test('RN-IAM-012: a password from the common leaked list is refused, whatever the case, with the other rules', function (): void {
    $policy = new PasswordPolicy(new FileCommonPasswords);

    expect(Violated::fields(fn () => $policy->validate('Senha123', 'Senha123')))->toBe([['PASSWORD_TOO_COMMON', 'password']])
        ->and(Violated::fields(fn () => $policy->validate('ODONTOLOGIA', 'odontologia')))->toBe([
            ['PASSWORD_CONFIRMATION_MISMATCH', 'password_confirmation'],
            ['PASSWORD_TOO_COMMON', 'password'],
        ])
        ->and($policy->validate('Sorriso#Teles2026', 'Sorriso#Teles2026')->value)->toBe('Sorriso#Teles2026');
});

test('RN-IAM-012: the common list ignores comments and blank lines and is read once', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'pw');
    file_put_contents($file, "# comentário\n\n  Segredo123  \n#outracoisa\n");
    $list = new FileCommonPasswords($file);

    expect($list->contains('segredo123'))->toBeTrue()
        ->and($list->contains('# comentário'))->toBeFalse()
        ->and($list->contains('#outracoisa'))->toBeFalse()
        ->and($list->contains(''))->toBeFalse();

    unlink($file);

    // Already in memory: the file is not read again.
    expect($list->contains('SEGREDO123'))->toBeTrue();
});

test('RN-IAM-012: a missing common list is an error, never "nothing is common"', function (): void {
    expect(fn () => (new FileCommonPasswords('/nao/existe.txt'))->contains('qualquer'))
        ->toThrow(RuntimeException::class, 'Common password list not found');
});

test('RN-IAM-012: the shipped list has only passwords of 8 or more characters', function (): void {
    $lines = array_filter(
        array_map(trim(...), file(FileCommonPasswords::DEFAULT_FILE) ?: []),
        static fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#'),
    );

    expect($lines)->not->toBeEmpty()
        ->and(array_filter($lines, static fn (string $line): bool => mb_strlen($line) < 8))->toBe([]);
});

test('ADR-0001: an empty password hash is a programming error', function (): void {
    expect(fn () => new PasswordHash('  '))->toThrow(InvalidArgumentException::class)
        ->and((new PasswordHash('$argon2id$x'))->value)->toBe('$argon2id$x');
});
