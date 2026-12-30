<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\Port;

use DateTimeImmutable;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\Plan\PlanVersion;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;

/** The e-mails about the subscription, recorded in the transaction of what they tell. */
interface InvoiceMailer
{
    /** RN-ASS-052 */
    public function invoiceIssued(Invoice $invoice, BillingContact $to, string $howToPay): void;

    /** RN-ASS-060: the invoice entered the grace. Once for each invoice. */
    public function invoiceOverdue(Invoice $invoice, BillingContact $to, string $howToPay): void;

    /**
     * RN-ASS-061: the account is blocked. Once for each block.
     *
     * @param  DateTimeImmutable  $on  the day it is told
     * @param  list<Invoice>  $blocking  the invoices past the grace
     */
    public function accountBlocked(Subscription $subscription, DateTimeImmutable $on, array $blocking, BillingContact $to, string $howToPay): void;

    /**
     * RN-ASS-042: the trial is about to end. Once for each notice and last day,
     * so an extended trial warns again.
     *
     * @param  int  $notice  TrialPeriod::FIRST_NOTICE or LAST_NOTICE
     * @param  PlanVersion  $version  the one of the first invoice
     */
    public function trialEnding(Subscription $subscription, int $notice, string $planName, PlanVersion $version, BillingContact $to): void;

    /**
     * RN-ASS-005: the account moved to the current version of its plan.
     *
     * @param  DateTimeImmutable  $newPriceFrom  invoices issued from this day on take the new price
     */
    public function planVersionChanged(Subscription $subscription, string $planName, PlanVersion $version, DateTimeImmutable $newPriceFrom, BillingContact $to): void;
}
