<?php

declare(strict_types=1);

use OdontoApp\Backoffice\Domain\Totp;
use OdontoApp\Backoffice\Domain\ValueObject\RecoveryCode;
use OdontoApp\Backoffice\Domain\ValueObject\TotpSecret;
use Tests\Support\Backoffice\Operators;

mutates(Totp::class, TotpSecret::class, RecoveryCode::class);

test('RN-BKO-009: the codes match the test vectors of RFC 6238 (SHA-1, last 6 digits)', function (int $unix, string $code): void {
    $at = (new DateTimeImmutable('@'.$unix));

    expect(Totp::codeAt(Operators::secret(), Totp::step($at)))->toBe($code);
})->with([
    [59, '287082'],
    [1111111109, '081804'],
    [1111111111, '050471'],
    [1234567890, '005924'],
    [2000000000, '279037'],
    [20000000000, '353130'],
]);

test('RN-BKO-009: a code is valid in its 30 s step and one step either way, and no further', function (): void {
    $now = Operators::at();
    $secret = Operators::secret();
    $step = Totp::step($now);

    expect(Totp::match($secret, Totp::codeAt($secret, $step), $now, null))->toBe($step)
        ->and(Totp::match($secret, Totp::codeAt($secret, $step - 1), $now, null))->toBe($step - 1)
        ->and(Totp::match($secret, Totp::codeAt($secret, $step + 1), $now, null))->toBe($step + 1)
        ->and(Totp::match($secret, Totp::codeAt($secret, $step - 2), $now, null))->toBeNull()
        ->and(Totp::match($secret, Totp::codeAt($secret, $step + 2), $now, null))->toBeNull();
});

test('RN-BKO-013: a code of a step already accepted, or older, is refused', function (): void {
    $now = Operators::at();
    $secret = Operators::secret();
    $step = Totp::step($now);

    expect(Totp::match($secret, Totp::codeAt($secret, $step), $now, $step))->toBeNull()
        ->and(Totp::match($secret, Totp::codeAt($secret, $step - 1), $now, $step - 1))->toBeNull()
        ->and(Totp::match($secret, Totp::codeAt($secret, $step), $now, $step - 1))->toBe($step)
        ->and(Totp::match($secret, Totp::codeAt($secret, $step + 1), $now, $step))->toBe($step + 1);
});

test('RN-BKO-009: only 6 digits are a code; spaces typed between them are ignored', function (): void {
    $now = Operators::at();
    $code = Operators::codeAt($now);

    expect(Totp::match(Operators::secret(), substr($code, 0, 3).' '.substr($code, 3), $now, null))->toBe(Totp::step($now))
        ->and(Totp::match(Operators::secret(), substr($code, 0, 5), $now, null))->toBeNull()
        ->and(Totp::match(Operators::secret(), $code.'0', $now, null))->toBeNull()
        ->and(Totp::match(Operators::secret(), 'abcdef', $now, null))->toBeNull()
        ->and(Totp::match(TotpSecret::fromBytes(str_repeat('x', 20)), $code, $now, null))->toBeNull();
});

test('RN-BKO-011: the secret has 160 bits and goes to the app in Base32 (RFC 4648), both ways', function (): void {
    $secret = Operators::secret();

    expect($secret->base32())->toBe('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ')
        ->and(TotpSecret::fromBase32('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ')->bytes)->toBe('12345678901234567890')
        ->and(TotpSecret::fromBase32('gezdgnbvgy3tqojqgezdgnbvgy3tqojq')->bytes)->toBe('12345678901234567890')
        ->and(fn () => TotpSecret::fromBytes('curto'))->toThrow(InvalidArgumentException::class, 'A TOTP secret has 20 bytes.')
        ->and(fn () => TotpSecret::fromBase32('GEZDGNBV1Y3TQOJQGEZDGNBVGY3TQOJQ'))->toThrow(InvalidArgumentException::class, 'only A-Z and 2-7')
        ->and(fn () => TotpSecret::fromBase32('GEZDGNBVGY3TQOJQ'))->toThrow(InvalidArgumentException::class);
});

test('RN-BKO-011: a random secret survives the trip through Base32', function (): void {
    $secret = TotpSecret::fromBytes(random_bytes(TotpSecret::BYTES));

    expect(TotpSecret::fromBase32($secret->base32())->bytes)->toBe($secret->bytes)
        ->and($secret->base32())->toMatch('/^[A-Z2-7]{32}$/');
});

test('RN-BKO-012: a recovery code is "xxxxx-xxxxx" in Base32, kept only as SHA-256 of what matters', function (): void {
    $code = RecoveryCode::fromRandomBytes("\x00\x01\x1f\x20\x3f\x40\xff\x7f\x80\x9f");

    expect($code->value)->toBe('ab7a7-a77a7')
        ->and($code->hash())->toBe(hash('sha256', 'ab7a7a77a7'))
        ->and(RecoveryCode::hashOf(' AB7A7 A77A7 '))->toBe($code->hash())
        ->and(RecoveryCode::hashOf('ab7a7a77a7'))->toBe($code->hash())
        ->and(fn () => RecoveryCode::fromRandomBytes('123456789'))->toThrow(InvalidArgumentException::class, 'needs 10 random bytes');
});

test('RN-BKO-012: a recovery code is told apart from a code of the authenticator by its shape', function (): void {
    expect(RecoveryCode::looksLikeOne('abcde-fgh23'))->toBeTrue()
        ->and(RecoveryCode::looksLikeOne('ABCDE FGH23'))->toBeTrue()
        ->and(RecoveryCode::looksLikeOne('123456'))->toBeFalse()
        ->and(RecoveryCode::looksLikeOne('abcde-fgh2'))->toBeFalse()
        ->and(RecoveryCode::looksLikeOne('abcde-fgh18'))->toBeFalse();
});
