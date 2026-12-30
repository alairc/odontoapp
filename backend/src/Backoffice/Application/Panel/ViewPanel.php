<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Panel;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituationRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituations;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\PlatformRevenue;
use OdontoApp\Subscriptions\Contracts\Accounts\Signups;

/**
 * What waits for the operator (RN-BKO-030, D-095): sign-ups, trials about to
 * end, invoices in grace, blocked accounts and the revenue expected in the
 * month. The days follow the calendar of Brasília, as in the lists (T-368).
 */
#[RequiresOperator]
final readonly class ViewPanel
{
    /** D-095: the trials that end in this many days, or less, stand out. */
    public const int TRIAL_ENDING_DAYS = 7;

    /** Lines of each list. */
    public const int LISTED = 10;

    public function __construct(
        private ClinicAccounts $accounts,
        private Signups $signups,
        private AccountSituations $situations,
        private AccountSubscriptions $subscriptions,
        private AccountInvoices $invoices,
        private PlatformRevenue $revenue,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED
     */
    public function handle(): PanelNumbers
    {
        $this->operators->operatorId();

        $situations = $this->situations->of($this->accounts->ids());
        $trials = self::inState($situations, AccountSituationRecord::TRIAL);
        $delinquent = self::inState($situations, AccountSituationRecord::DELINQUENT);
        $ending = $this->endingTrials($trials);
        $blocked = [];

        foreach ($delinquent as $id) {
            $since = $situations[$id->value]->delinquentSince;

            if ($since !== null) {
                $blocked[$id->value] = [$since, $situations[$id->value]->daysDelinquent];
            }
        }

        uasort($blocked, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $endingListed = array_slice($ending, 0, self::LISTED, true);
        $blockedListed = array_slice($blocked, 0, self::LISTED, true);
        $inGrace = $this->invoices->inGrace(self::LISTED);
        $names = $this->names([
            ...array_keys($endingListed),
            ...array_keys($blockedListed),
            ...array_map(static fn (InvoiceRecord $invoice): string => $invoice->clinicId->value, $inGrace->invoices),
        ]);

        return new PanelNumbers(
            $this->signups->queue(),
            count($trials),
            count($ending),
            self::lines($endingListed, $names),
            $inGrace,
            count($blocked),
            self::lines($blockedListed, $names),
            $this->revenue->ofCurrentMonth(),
            $names,
        );
    }

    /**
     * @param  array<string, AccountSituationRecord>  $situations
     * @return list<Uuid>
     */
    private static function inState(array $situations, string $state): array
    {
        return array_map(
            static fn (string $id): Uuid => new Uuid($id),
            array_keys(array_filter($situations, static fn (AccountSituationRecord $situation): bool => $situation->state === $state)),
        );
    }

    /**
     * @param  list<Uuid>  $trials
     * @return array<string, array{DateTimeImmutable, int}> the last day and the days left, by clinic_id, the nearest first
     */
    private function endingTrials(array $trials): array
    {
        $now = $this->clock->inTimeZone(new DateTimeZone(Clock::DEFAULT_TIME_ZONE))->now();
        $today = new DateTimeImmutable($now->format('Y-m-d'), new DateTimeZone('UTC'));
        $ending = [];

        foreach ($this->subscriptions->of($trials) as $id => $subscription) {
            $left = (int) $today->diff($subscription->trialEndsOn)->days;

            if ($left <= self::TRIAL_ENDING_DAYS) {
                $ending[$id] = [$subscription->trialEndsOn, $left];
            }
        }

        uasort($ending, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $ending;
    }

    /**
     * @param  list<string>  $clinicIds
     * @return array<string, string> trade name by clinic_id
     */
    private function names(array $clinicIds): array
    {
        $ids = array_map(static fn (string $id): Uuid => new Uuid($id), array_values(array_unique($clinicIds)));
        $names = [];

        foreach ($this->accounts->search('', $ids, 1, max(1, count($ids)))->accounts as $account) {
            $names[$account->clinicId->value] = $account->profile->tradeName;
        }

        return $names;
    }

    /**
     * @param  array<string, array{DateTimeImmutable, int}>  $listed
     * @param  array<string, string>  $names
     * @return list<PanelAccount>
     */
    private static function lines(array $listed, array $names): array
    {
        return array_map(static fn (string $id): PanelAccount => new PanelAccount($id, $names[$id] ?? '—', ...$listed[$id]), array_keys($listed));
    }
}
