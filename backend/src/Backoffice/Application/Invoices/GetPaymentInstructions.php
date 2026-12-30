<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Invoices;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;

/** The instructions of payment sent to the clinics (RN-ASS-052, RN-BKO-029). */
#[RequiresOperator]
final readonly class GetPaymentInstructions
{
    public function __construct(
        private AccountInvoices $invoices,
        private OperatorGate $operators,
    ) {}

    /**
     * @return string|null null while nobody wrote them
     *
     * @throws DomainException OPERATOR_REQUIRED
     */
    public function handle(): ?string
    {
        $this->operators->operatorId();

        return $this->invoices->paymentInstructions();
    }
}
