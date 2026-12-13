<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Domain\AccountStatus;
use OdontoApp\IdentityAccess\Domain\ProofOfWork;
use OdontoApp\IdentityAccess\Domain\ValueObject\LoginAttempts;

mutates(LoginAttempts::class, ProofOfWork::class, AccountStatus::class);

$at = static fn (string ...$times): array => array_map(
    static fn (string $time): DateTimeImmutable => new DateTimeImmutable("2026-12-12 {$time}", new DateTimeZone('UTC')),
    $times,
);

test('RN-IAM-017: 5 failures within 1 minute lock the login; 4 do not', function () use ($at): void {
    $now = $at('10:00:59')[0];

    expect((new LoginAttempts($at('10:00:00', '10:00:10', '10:00:20', '10:00:30')))->isLocked($now))->toBeFalse()
        ->and((new LoginAttempts($at('10:00:00', '10:00:10', '10:00:20', '10:00:30', '10:00:40')))->isLocked($now))->toBeTrue();
});

test('RN-IAM-017: failures older than 1 minute do not count for the lock', function () use ($at): void {
    $attempts = new LoginAttempts($at('09:59:59', '10:00:10', '10:00:20', '10:00:30', '10:00:40'));

    expect($attempts->isLocked($at('10:00:58.999999')[0]))->toBeTrue()
        ->and($attempts->isLocked($at('10:00:59')[0]))->toBeFalse();
});

test('RN-IAM-017: the lock ends when the oldest of the last 5 failures is 1 minute old, rounded up to whole seconds', function () use ($at): void {
    $attempts = new LoginAttempts($at('10:00:00.500', '10:00:10', '10:00:20', '10:00:30', '10:00:40'));

    expect($attempts->retryAfterSeconds($at('10:00:40')[0]))->toBe(21)
        ->and($attempts->retryAfterSeconds($at('10:01:00')[0]))->toBe(1)
        ->and($attempts->retryAfterSeconds($at('10:01:00.400')[0]))->toBe(1)
        ->and($attempts->retryAfterSeconds($at('10:01:00.500')[0]))->toBe(0)
        ->and((new LoginAttempts($at('10:00:00')))->retryAfterSeconds($at('10:00:01')[0]))->toBe(0);
});

test('RN-IAM-017: Retry-After is rounded up by a single microsecond, and exact seconds stay exact', function () use ($at): void {
    $attempts = new LoginAttempts($at('10:00:00', '10:00:00', '10:00:00', '10:00:00', '10:00:00'));

    expect($attempts->retryAfterSeconds($at('10:00:39.999999')[0]))->toBe(21)
        ->and($attempts->retryAfterSeconds($at('10:00:40')[0]))->toBe(20);
});

test('RN-IAM-017: with more than 5 failures, the lock lasts until only 4 remain in the minute', function () use ($at): void {
    $attempts = new LoginAttempts($at('10:00:00', '10:00:05', '10:00:10', '10:00:20', '10:00:30', '10:00:40'));

    // At 10:00:50 the window holds all 6; it drops to 4 when 10:00:05 is a minute old.
    expect($attempts->retryAfterSeconds($at('10:00:50')[0]))->toBe(15);
});

test('RN-IAM-017: the captcha is required after 3 failures within 15 minutes', function () use ($at): void {
    expect((new LoginAttempts($at('10:00:00', '10:05:00')))->requiresCaptcha($at('10:10:00')[0]))->toBeFalse()
        ->and((new LoginAttempts($at('10:00:00', '10:05:00', '10:10:00')))->requiresCaptcha($at('10:14:59')[0]))->toBeTrue()
        ->and((new LoginAttempts($at('10:00:00', '10:05:00', '10:10:00')))->requiresCaptcha($at('10:15:00')[0]))->toBeFalse();
});

test('RN-IAM-017: a new failure forgets the ones older than 15 minutes and keeps the order', function () use ($at): void {
    $attempts = (new LoginAttempts($at('10:05:00', '09:40:00', '10:00:00', '10:00:01')))->withFailure($at('10:15:00')[0]);

    expect(array_map(static fn (DateTimeImmutable $failure): string => $failure->format('H:i:s'), $attempts->failures))
        ->toBe(['10:00:01', '10:05:00', '10:15:00']);
});

test('RN-IAM-017: future instants (clock skew between servers) are ignored', function () use ($at): void {
    expect((new LoginAttempts($at('10:00:01', '10:00:02', '10:00:03', '10:00:04', '10:00:05')))->isLocked($at('10:00:00')[0]))->toBeFalse();
});

test('RN-IAM-017: instants are compared as the same moment in any time zone', function (): void {
    $utc = new DateTimeImmutable('2026-12-12 13:00:00', new DateTimeZone('UTC'));
    $saoPaulo = array_fill(0, 5, new DateTimeImmutable('2026-12-12 09:59:30', new DateTimeZone('America/Sao_Paulo')));

    expect((new LoginAttempts($saoPaulo))->isLocked($utc))->toBeTrue();
});

test('D-032: the proof of work counts the leading zero bits of the hash', function (): void {
    expect(ProofOfWork::leadingZeroBits("\xFF"))->toBe(0)
        ->and(ProofOfWork::leadingZeroBits("\x80"))->toBe(0)
        ->and(ProofOfWork::leadingZeroBits("\x7F"))->toBe(1)
        ->and(ProofOfWork::leadingZeroBits("\x40"))->toBe(1)
        ->and(ProofOfWork::leadingZeroBits("\x3F"))->toBe(2)
        ->and(ProofOfWork::leadingZeroBits("\x20"))->toBe(2)
        ->and(ProofOfWork::leadingZeroBits("\x1F"))->toBe(3)
        ->and(ProofOfWork::leadingZeroBits("\x10"))->toBe(3)
        ->and(ProofOfWork::leadingZeroBits("\x0F"))->toBe(4)
        ->and(ProofOfWork::leadingZeroBits("\x08"))->toBe(4)
        ->and(ProofOfWork::leadingZeroBits("\x01"))->toBe(7)
        ->and(ProofOfWork::leadingZeroBits("\x00\x01"))->toBe(15)
        ->and(ProofOfWork::leadingZeroBits("\x00\x00"))->toBe(16);
});

test('D-032: a solution is accepted only when its hash has the required zero bits', function (): void {
    $challenge = 'v1.desafio-ficticio';
    $solution = 0;
    while (ProofOfWork::leadingZeroBits(hash('sha256', "{$challenge}:{$solution}", true)) < 8) {
        $solution++;
    }

    $bits = ProofOfWork::leadingZeroBits(hash('sha256', "{$challenge}:{$solution}", true));

    expect(ProofOfWork::isSolved($challenge, (string) $solution, 8))->toBeTrue()
        ->and(ProofOfWork::isSolved($challenge, (string) $solution, $bits))->toBeTrue()
        ->and(ProofOfWork::isSolved($challenge, (string) $solution, $bits + 1))->toBeFalse();
});

test('D-032: a solution that is not a decimal counter of up to 20 digits is refused without hashing', function (string $solution): void {
    expect(ProofOfWork::isSolved('v1.desafio', $solution, 0))->toBeFalse();
})->with(['', ' 1', '1 ', '-1', '1.5', 'abc', str_repeat('9', 21), "1\n"]);

test('D-032: difficulty 0 accepts any well-formed solution, up to 20 digits', function (): void {
    expect(ProofOfWork::isSolved('v1.desafio', '0', 0))->toBeTrue()
        ->and(ProofOfWork::isSolved('v1.desafio', str_repeat('9', 20), 0))->toBeTrue();
});

test('RN-IAM-005: active and delinquent accounts log in; pending, refused, suspended and closed do not', function (AccountStatus $status, bool $allowed, string $label): void {
    expect($status->allowsLogin())->toBe($allowed)
        ->and($status->label())->toBe($label);
})->with([
    [AccountStatus::Active, true, 'ativa'],
    [AccountStatus::Delinquent, true, 'com pagamento em atraso'],
    [AccountStatus::Pending, false, 'aguardando aprovação'],
    [AccountStatus::Refused, false, 'recusada'],
    [AccountStatus::Suspended, false, 'suspensa'],
    [AccountStatus::Closed, false, 'encerrada'],
]);
