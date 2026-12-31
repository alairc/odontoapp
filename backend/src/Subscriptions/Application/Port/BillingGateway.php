<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\Port;

use OdontoApp\Subscriptions\Domain\Invoice\Invoice;

/**
 * How an invoice is charged (RN-ASS-055, ADR-0013 §6). In v1 an operator
 * records the payment; a gateway of PIX, boleto or card comes in later behind
 * this port and confirms the payment by itself.
 */
interface BillingGateway
{
    /**
     * Opens the charge of an invoice just issued, inside its transaction.
     *
     * @return string how the clinic pays it, for the e-mail (RN-ASS-052)
     */
    public function charge(Invoice $invoice): string;

    /** How the clinic pays what is already open, for the e-mails about late invoices. */
    public function howToPay(): string;
}
