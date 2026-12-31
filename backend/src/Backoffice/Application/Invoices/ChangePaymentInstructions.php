<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Invoices;

use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;

/** Edits the instructions of payment sent to the clinics (RN-ASS-052, RN-BKO-029). */
#[RequiresOperator]
final readonly class ChangePaymentInstructions
{
    public function __construct(
        private AccountInvoices $invoices,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, PAYMENT_INSTRUCTIONS_REQUIRED or PAYMENT_INSTRUCTIONS_TOO_LONG
     */
    public function handle(string $text, string $ip): void
    {
        $operator = $this->operators->operatorId();

        $this->invoices->updatePaymentInstructions($text);
        $this->audit->record('backoffice.payment_instructions_changed', $operator, $ip, null);
    }
}
