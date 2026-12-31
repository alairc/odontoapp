<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Accounts;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituationRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituations;
use OdontoApp\Subscriptions\Contracts\Accounts\ExpectedRevenue;
use OdontoApp\Subscriptions\Contracts\Accounts\PlatformRevenue;
use OdontoApp\Subscriptions\Domain\Billing\InvoicesToCome;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceStatus;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanLimits;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanTerms;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;
use stdClass;

/** PlatformRevenue from the invoices issued and the cycles to come of the subscriptions. */
final readonly class PostgresPlatformRevenue implements PlatformRevenue
{
    public function __construct(
        private DatabaseManager $db,
        private AccountSituations $situations,
        private Clock $clock,
    ) {}

    public function ofCurrentMonth(): ExpectedRevenue
    {
        $today = TrialPeriod::day($this->clock->inTimeZone(new DateTimeZone(Clock::DEFAULT_TIME_ZONE))->now());
        $firstDay = $today->modify('first day of this month');
        $lastDay = $today->modify('last day of this month');
        $issued = $this->db->connection()->table(PostgresAccountInvoices::VIEW)
            ->whereBetween('due_on', [$firstDay->format('Y-m-d'), $lastDay->format('Y-m-d')])
            ->groupBy('status')
            ->selectRaw('status, sum(price_cents - discount_cents) AS cents')
            ->pluck('cents', 'status');

        return new ExpectedRevenue(
            $firstDay,
            (int) $issued->get(InvoiceStatus::Paid->value),
            (int) $issued->get(InvoiceStatus::Open->value),
            $this->toIssue($today, $lastDay),
        );
    }

    private function toIssue(DateTimeImmutable $today, DateTimeImmutable $lastDay): int
    {
        $rows = $this->db->connection()->table(PostgresAccountSubscriptions::VIEW)->where('next_cycle_on', '<=', $lastDay->format('Y-m-d'))->get()->all();
        $situations = $this->situations->of(array_values(array_map(static fn (stdClass $row): Uuid => new Uuid($row->clinic_id), $rows)));
        $cents = 0;

        foreach ($rows as $row) {
            // RN-ASS-050: a blocked account receives no invoice.
            if (! in_array($situations[$row->clinic_id]->state, [AccountSituationRecord::DELINQUENT, AccountSituationRecord::SUSPENDED], true)) {
                $cents += self::toCome($row)->dueUntil($lastDay, $today)->cents;
            }
        }

        return $cents;
    }

    private static function toCome(stdClass $row): InvoicesToCome
    {
        // The price and the period are all that an invoice takes.
        $limits = new PlanLimits(null, null, null);

        return new InvoicesToCome(
            Timestamp::parse($row->next_cycle_on),
            (int) Timestamp::parse($row->first_cycle_on)->format('j'),
            new PlanTerms(new Money($row->price_cents), BillingPeriod::from($row->billing_period), $limits),
            new PlanTerms(new Money($row->billed_price_cents), BillingPeriod::from($row->billed_period), $limits),
            Timestamp::parseNullable($row->new_price_from),
        );
    }
}
