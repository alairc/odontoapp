<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Panel;

use OdontoApp\Subscriptions\Contracts\Accounts\ExpectedRevenue;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoicePage;
use OdontoApp\Subscriptions\Contracts\Accounts\SignupQueue;

/** The panel of the backoffice (RN-BKO-030). Each list has at most ViewPanel::LISTED lines; its total counts all. */
final readonly class PanelNumbers
{
    /**
     * @param  int  $trials  every account in trial
     * @param  list<PanelAccount>  $endingTrials  the nearest end first
     * @param  list<PanelAccount>  $delinquent  the longest block first
     * @param  array<string, string>  $accountNames  of the invoices in grace, by clinic_id
     */
    public function __construct(
        public SignupQueue $signups,
        public int $trials,
        public int $endingTrialsTotal,
        public array $endingTrials,
        public InvoicePage $inGrace,
        public int $delinquentTotal,
        public array $delinquent,
        public ExpectedRevenue $revenue,
        public array $accountNames,
    ) {}
}
