<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Subscriptions\Domain\Billing\InvoicesToCome;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanLimits;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanTerms;

/* The invoices still to be issued, for the expected revenue (RN-BKO-030, D-095). Due 5 days after the cycle starts. */

mutates(InvoicesToCome::class);

beforeEach(function (): void {
    $this->day = static fn (string $day): DateTimeImmutable => new DateTimeImmutable($day, new DateTimeZone('UTC'));
    $this->terms = static fn (int $cents, BillingPeriod $period = BillingPeriod::Monthly): PlanTerms => new PlanTerms(new Money($cents), $period, new PlanLimits(null, null, null));
    $this->due = function (string $nextCycleOn, string $lastDay, string $today, ?int $billingDay = null, ?PlanTerms $terms = null, ?string $newPriceFrom = null): int {
        $next = ($this->day)($nextCycleOn);

        return (new InvoicesToCome(
            $next,
            $billingDay ?? (int) $next->format('j'),
            $terms ?? ($this->terms)(19990),
            ($this->terms)(10000),
            $newPriceFrom === null ? null : ($this->day)($newPriceFrom),
        ))->dueUntil(($this->day)($lastDay), ($this->day)($today))->cents;
    };
});

test('RN-BKO-030: a cycle counts when its invoice falls due until the last day of the month', function (string $nextCycleOn, int $cents): void {
    expect(($this->due)($nextCycleOn, '2027-05-31', '2027-05-01'))->toBe($cents);
})->with([
    'due on the last day' => ['2027-05-26', 19990],
    'due on the first of the next month' => ['2027-05-27', 0],
    'starts today' => ['2027-05-01', 19990],
]);

test('RN-BKO-030: a cycle the routine is late with is issued today, so it is due 5 days from today', function (): void {
    expect(($this->due)('2027-05-20', '2027-05-31', '2027-05-26'))->toBe(19990)
        ->and(($this->due)('2027-05-20', '2027-05-31', '2027-05-27'))->toBe(0);
});

test('RN-BKO-030: two cycles may fall due in the same month', function (): void {
    // Issued on 26/02, due on 03/03; issued on 26/03, due on 31/03.
    expect(($this->due)('2027-02-26', '2027-03-31', '2027-02-26'))->toBe(39980);
});

test('RN-BKO-030: the billing day of a short month goes back to its own, and a yearly plan comes once', function (): void {
    expect(($this->due)('2027-02-28', '2027-04-04', '2027-02-28', 31))->toBe(19990)
        ->and(($this->due)('2027-02-28', '2027-04-05', '2027-02-28', 31))->toBe(39980)
        ->and(($this->due)('2027-02-28', '2027-12-31', '2027-02-28', 28, ($this->terms)(199900, BillingPeriod::Yearly)))->toBe(199900);
});

test('RN-ASS-005: each cycle takes the price of the day it starts', function (): void {
    expect(($this->due)('2027-05-10', '2027-05-31', '2027-05-01', newPriceFrom: '2027-05-11'))->toBe(10000)
        ->and(($this->due)('2027-05-10', '2027-05-31', '2027-05-01', newPriceFrom: '2027-05-10'))->toBe(19990)
        ->and(($this->due)('2027-05-10', '2027-06-30', '2027-05-01', newPriceFrom: '2027-06-10'))->toBe(29990);
});
