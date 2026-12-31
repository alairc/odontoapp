<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Account\AccountStanding;
use OdontoApp\Subscriptions\Domain\Account\Suspension;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;
use Tests\Support\IdentityAccess\Violated;

/* The situation of an account from the dates (ADR-0013 §3, PRD-009 §7 and §8). */

mutates(AccountStanding::class, Suspension::class, TrialPeriod::class);

$day = static fn (string $day): DateTimeImmutable => new DateTimeImmutable($day, new DateTimeZone('UTC'));

test('RN-ASS-060: no 10º dia de atraso o acesso continua e há aviso', function (string $due, string $today, string $regularizeBy) use ($day): void {
    $standing = new AccountStanding($day($today), $day('2027-01-01'), $day($due));

    expect($standing->state()->value)->toBe('active')
        ->and([$standing->isInGrace(), $standing->isDelinquent(), $standing->daysDelinquent(), $standing->delinquentSince()])->toBe([true, false, 0, null])
        ->and($standing->regularizeBy()?->format('Y-m-d'))->toBe($regularizeBy);
})->with([
    'the day after' => ['2027-05-06', '2027-05-07', '2027-05-16'],
    '10th day' => ['2027-05-06', '2027-05-16', '2027-05-16'],
    'over the end of the month' => ['2027-05-25', '2027-06-04', '2027-06-04'],
    'over February of a leap year' => ['2028-02-24', '2028-03-05', '2028-03-05'],
    'over the end of the year' => ['2027-12-28', '2028-01-07', '2028-01-07'],
]);

test('RN-ASS-061: no 11º dia a conta fica inadimplente', function (string $due, string $today, int $days, string $since) use ($day): void {
    $standing = new AccountStanding($day($today), $day('2027-01-01'), $day($due));

    expect($standing->state()->value)->toBe('delinquent')
        ->and([$standing->isInGrace(), $standing->isDelinquent(), $standing->daysDelinquent()])->toBe([false, true, $days])
        ->and($standing->delinquentSince()?->format('Y-m-d'))->toBe($since);
})->with([
    '11th day' => ['2027-05-06', '2027-05-17', 1, '2027-05-17'],
    'over the end of the month' => ['2027-05-25', '2027-06-05', 1, '2027-06-05'],
    'over February of a leap year' => ['2028-02-24', '2028-03-06', 1, '2028-03-06'],
    // RN-ASS-066, CA-ASS-013: it never changes by itself.
    '200 days' => ['2027-05-06', '2027-12-02', 200, '2027-05-17'],
]);

test('RN-ASS-060: on the due date nothing is overdue', function () use ($day): void {
    $standing = new AccountStanding($day('2027-05-06'), $day('2027-01-01'), $day('2027-05-06'));

    expect($standing->state()->value)->toBe('active')
        ->and([$standing->isInGrace(), $standing->regularizeBy()])->toBe([false, null]);
});

test('RN-ASS-042: the trial lasts until its last day, included', function (string $today, string $state, ?int $left) use ($day): void {
    $standing = new AccountStanding($day($today), $day('2027-04-30'));

    expect([$standing->state()->value, $standing->trialDaysLeft()])->toBe([$state, $left]);
})->with([
    ['2027-04-20', 'trial', 10],
    ['2027-04-30', 'trial', 0],
    ['2027-05-01', 'active', null],
]);

test('RN-ASS-025: an account without plan is active', function () use ($day): void {
    $standing = new AccountStanding($day('2027-05-01'));

    expect([$standing->state()->value, $standing->trialDaysLeft(), $standing->regularizeBy()])->toBe(['active', null, null]);
});

test('RN-BKO-023: the suspension comes before the trial and the delinquency', function () use ($day): void {
    $trial = new AccountStanding($day('2027-04-20'), $day('2027-04-30'), null, true);
    $delinquent = new AccountStanding($day('2027-05-17'), $day('2027-04-30'), $day('2027-05-06'), true);

    expect([$trial->state()->value, $delinquent->state()->value, $delinquent->isDelinquent()])->toBe(['suspended', 'suspended', true]);
});

test('RN-ASS-042: e-mails with 10 and with 3 days left', function (int $left, ?int $notice): void {
    expect(TrialPeriod::noticeFor($left))->toBe($notice);
})->with([[11, null], [10, 10], [4, 10], [3, 3], [0, 3]]);

test('RN-BKO-023: a suspension is lifted once, on a day of the calendar of the clinic', function (): void {
    $saoPaulo = new DateTimeZone('America/Sao_Paulo');
    $suspension = new Suspension(new Uuid('01936a00-0000-7000-8000-0000000000a1'), new Uuid('01936a00-0000-7000-8000-0000000000c1'), new DateTimeImmutable('2027-05-01 23:30:00', $saoPaulo), 'Pedido da clínica');
    expect([$suspension->liftedAt(), $suspension->liftedOn(), $suspension->liftReason()])->toBe([null, null, null]);

    $suspension->lift('Resolvido', new DateTimeImmutable('2027-05-03 23:30:00', $saoPaulo));

    expect([$suspension->suspendedOn()->format('Y-m-d'), $suspension->liftedOn()?->format('Y-m-d'), $suspension->liftReason()])->toBe(['2027-05-01', '2027-05-03', 'Resolvido'])
        ->and(Violated::error(fn () => $suspension->lift('De novo', new DateTimeImmutable('2027-05-04')))->errorCode)->toBe('ACCOUNT_NOT_SUSPENDED')
        ->and($suspension->liftReason())->toBe('Resolvido');
});
