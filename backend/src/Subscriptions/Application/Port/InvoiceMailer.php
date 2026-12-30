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

    /**
     * RN-ASS-005: the account moved to the current version of its plan.
     *
     * @param  DateTimeImmutable  $newPriceFrom  invoices issued from this day on take the new price
     */
    public function planVersionChanged(Subscription $subscription, string $planName, PlanVersion $version, DateTimeImmutable $newPriceFrom, BillingContact $to): void;
}
